<?php

namespace App\Services\Financeiro;

use App\Models\ContaFinanceira;
use App\Models\ExtratoImportado;
use App\Models\ExtratoLinha;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Le OFX e CSV. Portado do alugia.
 *
 * OFX e SGML, nao XML: tag sem fechamento e legal e parser XML recusa o arquivo. Sao
 * cinco campos por transacao, entao a extracao e por expressao regular sobre os blocos
 * `<STMTTRN>`, sem biblioteca nova.
 *
 * Reimportar e seguro. Extrato costuma vir com datas sobrepostas, e a unique
 * (conta, documento) descarta o que ja existe. Linha de CSV sem documento ganha uma
 * chave pelo proprio conteudo, com a ordem entre as iguais: dois pix de mesmo valor no
 * mesmo dia sao dois movimentos, e o mesmo arquivo de novo nao e movimento nenhum.
 */
class ImportarExtrato
{
    /** @return array{importadas: int, ignoradas: int} */
    public function importar(ContaFinanceira $conta, string $conteudo, string $nomeArquivo, ?User $autor = null): array
    {
        // Banco brasileiro ainda exporta em Latin-1, e o MySQL recusa byte invalido.
        if (! mb_check_encoding($conteudo, 'UTF-8')) {
            $conteudo = mb_convert_encoding($conteudo, 'UTF-8', 'ISO-8859-1');
        }

        $formato = $this->formato($conteudo, $nomeArquivo);
        $linhas = $this->comDocumento($formato === 'ofx' ? $this->lerOfx($conteudo) : $this->lerCsv($conteudo));

        if ($linhas === []) {
            throw new InvalidArgumentException('Nenhum movimento encontrado no arquivo. Confira o formato e o período.');
        }

        return DB::transaction(function () use ($conta, $linhas, $formato, $nomeArquivo, $autor): array {
            $datas = array_column($linhas, 'data');

            $extrato = ExtratoImportado::create([
                'conta_id' => $conta->id,
                'nome_arquivo' => mb_substr($nomeArquivo, 0, 255),
                'formato' => $formato,
                'periodo_inicio' => min($datas),
                'periodo_fim' => max($datas),
                'importado_por' => $autor?->id,
            ]);

            $conhecidos = ExtratoLinha::query()->where('conta_id', $conta->id)
                ->whereIn('documento', array_column($linhas, 'documento'))
                ->pluck('documento')
                ->flip();
            $importadas = 0;

            foreach ($linhas as $linha) {
                if ($conhecidos->has($linha['documento'])) {
                    continue;
                }

                ExtratoLinha::create([...$linha, 'extrato_id' => $extrato->id, 'conta_id' => $conta->id]);
                $conhecidos->put($linha['documento'], true);
                $importadas++;
            }

            $extrato->update(['total_linhas' => $importadas]);

            return ['importadas' => $importadas, 'ignoradas' => count($linhas) - $importadas];
        });
    }

    private function formato(string $conteudo, string $nomeArquivo): string
    {
        if (str_contains(strtoupper($conteudo), '<STMTTRN>')) {
            return 'ofx';
        }

        if (str_ends_with(strtolower($nomeArquivo), '.ofx')) {
            throw new InvalidArgumentException('O arquivo OFX não contém nenhuma transação.');
        }

        return 'csv';
    }

    /**
     * @param  list<array{data: string, descricao: string, valor: float, documento: string|null}>  $linhas
     * @return list<array{data: string, descricao: string, valor: float, documento: string}>
     */
    private function comDocumento(array $linhas): array
    {
        $vistas = [];

        return array_map(function (array $linha) use (&$vistas): array {
            $chave = "{$linha['data']}|{$linha['descricao']}|{$linha['valor']}";
            $vistas[$chave] = ($vistas[$chave] ?? 0) + 1;

            return [
                ...$linha,
                'descricao' => mb_substr($linha['descricao'], 0, 255),
                'documento' => mb_substr($linha['documento'] ?? 'h:'.sha1("{$chave}|{$vistas[$chave]}"), 0, 120),
            ];
        }, $linhas);
    }

    /** @return list<array{data: string, descricao: string, valor: float, documento: string|null}> */
    private function lerOfx(string $conteudo): array
    {
        // O fechamento do bloco tambem e opcional na pratica: o proximo bloco encerra este.
        preg_match_all('/<STMTTRN>(.*?)(?=<\/STMTTRN>|<STMTTRN>|<\/BANKTRANLIST>|\z)/is', $conteudo, $blocos);

        $linhas = [];

        foreach ($blocos[1] as $bloco) {
            $data = $this->tag($bloco, 'DTPOSTED');
            $valor = $this->tag($bloco, 'TRNAMT');

            if ($data === null || $valor === null) {
                continue;
            }

            $linhas[] = [
                // Pode vir com hora e fuso colados: `20260815120000[-3:BRT]`.
                'data' => CarbonImmutable::createFromFormat('Ymd', substr($data, 0, 8))->toDateString(),
                'descricao' => $this->tag($bloco, 'MEMO') ?? $this->tag($bloco, 'NAME') ?? 'Movimento sem descrição',
                'valor' => (float) str_replace(',', '.', $valor),
                'documento' => $this->tag($bloco, 'FITID'),
            ];
        }

        return $linhas;
    }

    private function tag(string $bloco, string $tag): ?string
    {
        if (preg_match("/<{$tag}>([^<\r\n]*)/i", $bloco, $achado) !== 1) {
            return null;
        }

        $valor = trim($achado[1]);

        return $valor === '' ? null : $valor;
    }

    /**
     * CSV `data;descricao;valor[;documento]`, com `;` ou `,`. Cabecalho e rodape do banco
     * caem fora por nao terem data na primeira coluna.
     *
     * @return list<array{data: string, descricao: string, valor: float, documento: string|null}>
     */
    private function lerCsv(string $conteudo): array
    {
        $conteudo = preg_replace('/^\xEF\xBB\xBF/', '', $conteudo) ?? $conteudo;
        $separador = substr_count($conteudo, ';') >= substr_count($conteudo, ',') ? ';' : ',';
        $linhas = [];

        foreach (preg_split('/\r\n|\r|\n/', trim($conteudo)) ?: [] as $bruta) {
            $campos = array_map(fn (?string $campo): string => trim((string) $campo), str_getcsv($bruta, $separador, '"', ''));

            if (count($campos) < 3) {
                continue;
            }

            $data = $this->dataDoCsv($campos[0]);

            if ($data !== null) {
                $linhas[] = [
                    'data' => $data,
                    'descricao' => $campos[1] !== '' ? $campos[1] : 'Movimento sem descrição',
                    'valor' => $this->valorDoCsv($campos[2]),
                    'documento' => ($campos[3] ?? '') !== '' ? $campos[3] : null,
                ];
            }
        }

        return $linhas;
    }

    private function dataDoCsv(string $bruta): ?string
    {
        foreach (['d/m/Y', 'Y-m-d', 'd-m-Y'] as $formato) {
            try {
                return CarbonImmutable::createFromFormat($formato, $bruta)->toDateString();
            } catch (Throwable) {
                continue;
            }
        }

        return null;
    }

    /** O separador decimal e o ultimo simbolo: `1.234,56` e `1,234.56` dao o mesmo numero. */
    private function valorDoCsv(string $bruta): float
    {
        $bruta = str_replace(['R$', ' ', "\u{A0}"], '', $bruta);
        $virgula = strrpos($bruta, ',');
        $ponto = strrpos($bruta, '.');

        if ($virgula !== false && ($ponto === false || $virgula > $ponto)) {
            return (float) str_replace(',', '.', str_replace('.', '', $bruta));
        }

        return (float) str_replace(',', '', $bruta);
    }
}

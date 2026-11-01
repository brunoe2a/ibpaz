<?php

namespace App\Http\Controllers\Patrimonio;

use App\Exports\TabelaExport;
use App\Http\Controllers\Controller;
use App\Models\Bem;
use App\Models\BemMovimento;
use App\Models\Congregacao;
use App\Models\Inventario;
use App\Models\InventarioItem;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class RelatorioPatrimonioController extends Controller
{
    public const RELATORIOS = ['por-setor', 'por-categoria', 'valor', 'baixados', 'emprestimos', 'divergencias'];

    public function gerar(Request $request, string $relatorio): Response
    {
        abort_unless(in_array($relatorio, self::RELATORIOS, true), 404);
        $usuario = $request->user();
        $veValor = BemController::veValor($usuario);
        abort_if($relatorio === 'valor' && ! $veValor, 403);

        $bens = Bem::query()->visiveisPara($usuario)->with(['setor:id,nome', 'categoria'])
            ->when($request->filled('congregacao_id'), fn (Builder $q) => $q->where('congregacao_id', $request->integer('congregacao_id')));

        $tabela = match ($relatorio) {
            'por-setor' => $this->agrupado((clone $bens)->emUso(), 'setor', 'Setor', $veValor),
            'por-categoria' => $this->agrupado((clone $bens)->emUso(), 'categoria', 'Categoria', $veValor),
            'valor' => $this->valor((clone $bens)->emUso()),
            'baixados' => $this->baixados((clone $bens)->where('status', 'baixado'), $veValor),
            'emprestimos' => $this->emprestimos((clone $bens)->where('status', 'emprestado')),
            default => $this->divergencias($request),
        };

        if ($request->query('formato') === 'excel') {
            return Excel::download(new TabelaExport($tabela['colunas'], $tabela['linhas']), "patrimonio-{$relatorio}.xlsx");
        }

        return Pdf::loadView('pdf.relatorio', [
            ...$tabela,
            'totais' => null,
            'congregacaoNome' => $usuario->veTodasCongregacoes() ? 'IBPaz' : Congregacao::query()->whereKey($usuario->congregacao_id)->value('nome'),
            // Quem esta com o bem e dado pessoal.
            'avisoLgpd' => $relatorio === 'emprestimos',
        ])->setPaper('a4')->download("patrimonio-{$relatorio}.pdf");
    }

    /**
     * @param  Builder<Bem>  $bens
     * @return array<string, mixed>
     */
    private function agrupado(Builder $bens, string $relacao, string $rotulo, bool $veValor): array
    {
        $linhas = array_values($bens->get()->groupBy(fn (Bem $b): string => (string) ($b->{$relacao}->nome ?? 'Sem '.strtolower($rotulo)))
            ->map(fn ($grupo, $nome): array => $veValor
                ? [(string) $nome, (string) $grupo->count(), number_format((float) $grupo->sum('valor_aquisicao'), 2, ',', '.')]
                : [(string) $nome, (string) $grupo->count()])
            ->all());

        return ['titulo' => 'Inventário por '.strtolower($rotulo), 'subtitulo' => null, 'colunas' => $veValor ? [$rotulo, 'Bens', 'Valor (R$)'] : [$rotulo, 'Bens'], 'linhas' => $linhas];
    }

    /**
     * @param  Builder<Bem>  $bens
     * @return array<string, mixed>
     */
    private function valor(Builder $bens): array
    {
        $linhas = array_values($bens->orderBy('plaqueta')->get()->map(fn (Bem $b): array => [
            $b->plaqueta, $b->nome,
            number_format((float) $b->valor_aquisicao, 2, ',', '.'),
            number_format((float) $b->valorDepreciado(), 2, ',', '.'),
        ])->all());

        return ['titulo' => 'Valor total e depreciado', 'subtitulo' => 'Depreciação linear, só para consulta', 'colunas' => ['Plaqueta', 'Bem', 'Aquisição (R$)', 'Atual (R$)'], 'linhas' => $linhas];
    }

    /**
     * @param  Builder<Bem>  $bens
     * @return array<string, mixed>
     */
    private function baixados(Builder $bens, bool $veValor): array
    {
        $linhas = array_values($bens->orderByDesc('baixado_em')->get()->map(function (Bem $b) use ($veValor): array {
            $linha = [$b->plaqueta, $b->nome, (string) $b->baixado_em?->format('d/m/Y'), Bem::MOTIVOS_BAIXA[$b->motivo_baixa ?? ''] ?? ''];

            return $veValor ? [...$linha, number_format((float) $b->valor_baixa, 2, ',', '.')] : $linha;
        })->all());

        return ['titulo' => 'Bens baixados', 'subtitulo' => null, 'colunas' => $veValor ? ['Plaqueta', 'Bem', 'Baixa', 'Motivo', 'Valor (R$)'] : ['Plaqueta', 'Bem', 'Baixa', 'Motivo'], 'linhas' => $linhas];
    }

    /**
     * @param  Builder<Bem>  $bens
     * @return array<string, mixed>
     */
    private function emprestimos(Builder $bens): array
    {
        $linhas = array_values($bens->orderBy('previsao_devolucao')->get()->map(function (Bem $b): array {
            $movimento = BemMovimento::query()->where('bem_id', $b->id)->where('tipo', 'emprestimo')->with('membroDestino:id,nome')->latest('id')->first();

            return [$b->plaqueta, $b->nome, (string) ($movimento->membroDestino->nome ?? $movimento->destino_pessoa ?? ''), (string) $b->previsao_devolucao?->format('d/m/Y')];
        })->all());

        return ['titulo' => 'Empréstimos em aberto', 'subtitulo' => null, 'colunas' => ['Plaqueta', 'Bem', 'Com quem', 'Previsão'], 'linhas' => $linhas];
    }

    /** @return array<string, mixed> */
    private function divergencias(Request $request): array
    {
        $usuario = $request->user();
        $inventario = Inventario::query()
            ->when(! $usuario->veTodasCongregacoes(), fn ($q) => $q->where('congregacao_id', $usuario->congregacao_id))
            ->findOrFail($request->integer('inventario_id'));

        $linhas = array_values($inventario->itens()->whereIn('situacao', ['outro_setor', 'nao_encontrado'])
            ->with(['bem:id,plaqueta,nome', 'setorEsperado:id,nome', 'setorEncontrado:id,nome'])->get()
            ->map(fn (InventarioItem $i): array => [
                (string) $i->bem?->plaqueta, (string) $i->bem?->nome, InventarioItem::SITUACOES[$i->situacao],
                (string) $i->setorEsperado?->nome, (string) $i->setorEncontrado?->nome,
            ])->all());

        return ['titulo' => 'Divergências do inventário', 'subtitulo' => $inventario->nome, 'colunas' => ['Plaqueta', 'Bem', 'Situação', 'Setor esperado', 'Setor encontrado'], 'linhas' => $linhas];
    }
}

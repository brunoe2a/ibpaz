<?php

namespace App\Http\Requests\Site;

use App\Rules\CongregacaoPermitida;
use App\Support\TextoRico;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConfiguracaoRequest extends FormRequest
{
    public const MAX_ITENS = 12;

    public function authorize(): bool
    {
        return $this->user()?->can('site.editar') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $url = ['nullable', 'string', 'max:255', 'url:https,http'];

        return [
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($this->user())],
            'apresentacao' => ['nullable', 'string', 'max:20000'],
            'missao' => ['nullable', 'string', 'max:2000'],
            'visao' => ['nullable', 'string', 'max:2000'],
            'valores' => ['nullable', 'array', 'max:'.self::MAX_ITENS],
            'valores.*.titulo' => ['required', 'string', 'max:120'],
            'valores.*.texto' => ['nullable', 'string', 'max:600'],
            'notas' => ['nullable', 'array', 'max:'.self::MAX_ITENS],
            'notas.*.titulo' => ['required', 'string', 'max:120'],
            'notas.*.texto' => ['nullable', 'string', 'max:600'],
            'whatsapp' => ['nullable', 'regex:/^\d+$/', 'min:10', 'max:13'],
            'instagram_url' => $url,
            'facebook_url' => $url,
            'youtube_url' => $url,
            'grupo_whatsapp_url' => $url,
            'mapa_url' => $url,
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'pix_tipo' => ['nullable', Rule::in(['email', 'cnpj', 'telefone', 'aleatoria'])],
            'pix_chave' => ['nullable', 'string', 'max:140'],
            'pix_recebedor' => ['nullable', 'string', 'max:140'],
            'cnpj' => ['nullable', 'regex:/^\d+$/', 'size:14'],
            'pix_qr_imagem' => ['nullable', 'image', 'max:8192'],
            'pg_coordenacao_nome' => ['nullable', 'string', 'max:140'],
            'pg_coordenacao_whatsapp' => ['nullable', 'regex:/^\d+$/', 'min:10', 'max:13'],
            'pg_texto' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'congregacao_id' => 'congregação',
            'apresentacao' => 'apresentação',
            'missao' => 'missão',
            'visao' => 'visão',
            'valores.*.titulo' => 'título',
            'valores.*.texto' => 'texto',
            'notas.*.titulo' => 'título',
            'notas.*.texto' => 'texto',
            'instagram_url' => 'link do Instagram',
            'facebook_url' => 'link do Facebook',
            'youtube_url' => 'link do YouTube',
            'grupo_whatsapp_url' => 'link do grupo de WhatsApp',
            'mapa_url' => 'link do mapa',
            'pix_tipo' => 'tipo da chave PIX',
            'pix_chave' => 'chave PIX',
            'pix_recebedor' => 'recebedor',
            'pix_qr_imagem' => 'QR code',
            'pg_coordenacao_nome' => 'nome da coordenação',
            'pg_coordenacao_whatsapp' => 'WhatsApp da coordenação',
            'pg_texto' => 'texto dos pequenos grupos',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'whatsapp.regex' => 'Informe só os números, com DDD (ex.: 65999998888).',
            'pg_coordenacao_whatsapp.regex' => 'Informe só os números, com DDD (ex.: 65999998888).',
            'cnpj.regex' => 'Informe só os 14 números do CNPJ.',
            'url' => 'Informe um endereço completo, começando com https://.',
        ];
    }

    /**
     * Dados prontos para gravar: texto rico limpo e listas sem chaves soltas.
     * A imagem do QR e tratada a parte, pelo controller.
     *
     * @return array<string, mixed>
     */
    public function dadosDaConfiguracao(): array
    {
        $dados = $this->safe()->except(['pix_qr_imagem', 'congregacao_id']);
        $dados['apresentacao'] = TextoRico::limpar($dados['apresentacao'] ?? null);

        foreach (['valores', 'notas'] as $lista) {
            /** @var array<int, array{titulo: string, texto?: string|null}> $itens */
            $itens = $dados[$lista] ?? [];

            $dados[$lista] = array_map(
                fn (array $item): array => [
                    'titulo' => trim($item['titulo']),
                    'texto' => trim((string) ($item['texto'] ?? '')),
                ],
                array_values($itens),
            );
        }

        return $dados;
    }
}

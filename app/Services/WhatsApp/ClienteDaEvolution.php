<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsAppConexao;
use App\Support\TelefoneWhatsApp;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Evolution API v2, porte do `alugia`. La a credencial vem da plataforma; aqui cada
 * conexao cadastrada traz a sua URL e a sua chave. Sem SDK: so o `Http::` do Laravel.
 *
 * A URL e digitada na tela, por isso nao segue redirecionamento.
 */
class ClienteDaEvolution
{
    /** Criacao e escrita: a Evolution sobe um socket do Baileys, pode demorar. */
    private const TIMEOUT_ESCRITA = 15;

    /** Leitura roda dentro do request da tela: Evolution fora nao trava. */
    private const TIMEOUT_LEITURA = 4;

    /**
     * Mudar esta lista exige reconfigurar as conexoes que ja existem: e o que
     * `ibpaz:atualizar-webhooks-whatsapp` faz, no boot.
     */
    public const EVENTOS_DO_WEBHOOK = ['CONNECTION_UPDATE', 'MESSAGES_UPSERT', 'MESSAGES_UPDATE'];

    public function __construct(private readonly WhatsAppConexao $conexao) {}

    public static function assinaturaDosEventos(): string
    {
        return implode(',', self::EVENTOS_DO_WEBHOOK);
    }

    public function criarInstancia(): void
    {
        $resposta = $this->chamar(fn () => $this->http(self::TIMEOUT_ESCRITA)->post($this->base().'/instance/create', [
            'instanceName' => $this->conexao->instancia,
            'integration' => 'WHATSAPP-BAILEYS',
            'qrcode' => true,
        ]));

        if ($resposta->failed()) {
            throw new EnvioWhatsAppFalhou('A Evolution não criou a instância ('.$resposta->status().'): '.$this->seguro($resposta->body()));
        }
    }

    public function configurarWebhook(string $url, string $segredo): void
    {
        $resposta = $this->chamar(fn () => $this->http(self::TIMEOUT_ESCRITA)->post($this->url('webhook/set'), [
            'webhook' => [
                'enabled' => true,
                'url' => $url,
                'byEvents' => false,
                'base64' => false,
                'headers' => ['X-Webhook-Token' => $segredo],
                'events' => self::EVENTOS_DO_WEBHOOK,
            ],
        ]), $segredo);

        if ($resposta->failed()) {
            throw new EnvioWhatsAppFalhou('A Evolution não gravou o webhook ('.$resposta->status().'): '.$this->seguro($resposta->body(), $segredo));
        }
    }

    /** @return array{url: string, eventos: list<string>} */
    public function webhookAtual(): array
    {
        $resposta = $this->chamar(fn () => $this->http(self::TIMEOUT_LEITURA)->get($this->url('webhook/find')));

        if ($resposta->failed()) {
            throw new EnvioWhatsAppFalhou('A Evolution não devolveu o webhook ('.$resposta->status().').');
        }

        $url = $resposta->json('url') ?? $resposta->json('webhook.url');
        $eventos = $resposta->json('events') ?? $resposta->json('webhook.events');

        return [
            'url' => is_string($url) ? trim($url) : '',
            'eventos' => is_array($eventos) ? array_values(array_filter($eventos, 'is_string')) : [],
        ];
    }

    /** @return array{base64: string|null, pairingCode: string|null} */
    public function qrCode(): array
    {
        $resposta = $this->chamar(fn () => $this->http(self::TIMEOUT_ESCRITA)->get($this->url('instance/connect')));

        if ($resposta->failed()) {
            throw new EnvioWhatsAppFalhou('A Evolution não gerou o QR Code ('.$resposta->status().'): '.$this->seguro($resposta->body()));
        }

        $base64 = $resposta->json('base64');
        $codigo = $resposta->json('pairingCode');

        return [
            'base64' => is_string($base64) && str_starts_with($base64, 'data:image/') ? $base64 : null,
            'pairingCode' => is_string($codigo) && $codigo !== '' ? $codigo : null,
        ];
    }

    /**
     * Unico lugar que traduz a resposta da Evolution. Na duvida, inconclusivo: 5xx, 429
     * ou reconexao do Baileys nunca podem virar queda.
     */
    public function estado(): EstadoConexao
    {
        try {
            $estado = $this->http(self::TIMEOUT_LEITURA)->get($this->url('instance/connectionState'));

            if ($estado->status() === 404) {
                return new EstadoConexao(EstadoConexao::INEXISTENTE);
            }

            if ($estado->failed()) {
                return new EstadoConexao(EstadoConexao::INDISPONIVEL);
            }

            $situacao = $estado->json('instance.state');

            if ($situacao === 'connecting') {
                return new EstadoConexao(EstadoConexao::RECONECTANDO);
            }

            if ($situacao !== 'open') {
                return new EstadoConexao(EstadoConexao::DESCONECTADO);
            }

            // `open` exige numero pareado: sem o `fetchInstances` nao da para saber se e
            // sessao viva ou instancia que nunca leu o QR.
            $dados = $this->http(self::TIMEOUT_LEITURA)->get($this->base().'/instance/fetchInstances', [
                'instanceName' => $this->conexao->instancia,
            ]);

            if ($dados->failed()) {
                return new EstadoConexao(EstadoConexao::INDISPONIVEL);
            }
        } catch (Throwable) {
            return new EstadoConexao(EstadoConexao::INDISPONIVEL);
        }

        $numero = $this->numeroPareado($dados->json());

        return $numero !== null
            ? new EstadoConexao(EstadoConexao::CONECTADO, $numero)
            : new EstadoConexao(EstadoConexao::AGUARDANDO_QR);
    }

    public function desconectar(): void
    {
        $resposta = $this->chamar(fn () => $this->http(self::TIMEOUT_ESCRITA)->delete($this->url('instance/logout')));

        // 400 ou 404: ja nao havia aparelho pareado, que era o objetivo.
        if ($resposta->failed() && ! in_array($resposta->status(), [400, 404], true)) {
            throw new EnvioWhatsAppFalhou('A Evolution não desconectou ('.$resposta->status().'): '.$this->seguro($resposta->body()));
        }
    }

    public function removerInstancia(): void
    {
        $resposta = $this->chamar(fn () => $this->http(self::TIMEOUT_ESCRITA)->delete($this->url('instance/delete')));

        if ($resposta->failed() && $resposta->status() !== 404) {
            throw new EnvioWhatsAppFalhou('A Evolution não removeu a instância ('.$resposta->status().'): '.$this->seguro($resposta->body()));
        }
    }

    /** Devolve o id da mensagem. 200 sem `key.id` nao e sucesso. */
    public function enviarTexto(string $telefone, string $texto): string
    {
        $numero = TelefoneWhatsApp::normalizar($telefone);

        if ($numero === null) {
            throw new EnvioWhatsAppFalhou('Telefone não reconhecido para WhatsApp.');
        }

        $resposta = $this->chamar(fn () => $this->http(self::TIMEOUT_ESCRITA)->post($this->url('message/sendText'), [
            'number' => $numero,
            'text' => $texto,
        ]));

        if ($resposta->failed()) {
            throw new EnvioWhatsAppFalhou('Evolution respondeu '.$resposta->status().': '.$this->seguro($resposta->body()));
        }

        $id = (string) ($resposta->json('key.id') ?? '');

        if ($id === '') {
            throw new EnvioWhatsAppFalhou('Evolution respondeu sucesso sem id de mensagem: '.$this->seguro($resposta->body()));
        }

        return $id;
    }

    /** Lista ou objeto, conforme a versao. A Evolution nao garante tipo nenhum. */
    private function numeroPareado(mixed $json): ?string
    {
        $lista = is_array($json) && array_is_list($json) ? $json : [$json];

        foreach ($lista as $item) {
            if (! is_array($item)) {
                continue;
            }

            $nome = $item['name'] ?? ($item['instance']['instanceName'] ?? null);

            if ($nome !== $this->conexao->instancia) {
                continue;
            }

            $dono = $item['ownerJid'] ?? ($item['instance']['owner'] ?? null);

            if (! is_string($dono) || $dono === '') {
                return null;
            }

            $digitos = explode(':', explode('@', $dono)[0])[0];

            return preg_match('/^\d{10,15}$/', $digitos) === 1 ? $digitos : null;
        }

        return null;
    }

    /** @param callable(): Response $chamada */
    private function chamar(callable $chamada, string ...$segredos): Response
    {
        try {
            return $chamada();
        } catch (Throwable $e) {
            throw new EnvioWhatsAppFalhou('Falha de rede ao falar com a Evolution: '.$this->seguro($e->getMessage(), ...$segredos), 0, $e);
        }
    }

    private function http(int $timeout): PendingRequest
    {
        return Http::timeout($timeout)
            ->connectTimeout(min($timeout, self::TIMEOUT_ESCRITA))
            ->withoutRedirecting()
            ->acceptJson()
            ->withHeaders(['apikey' => $this->conexao->api_key]);
    }

    private function url(string $caminho): string
    {
        return $this->base().'/'.$caminho.'/'.rawurlencode($this->conexao->instancia);
    }

    private function base(): string
    {
        return rtrim($this->conexao->base_url, '/');
    }

    /** O corpo pode ir para log e banco: truncado e com os segredos redigidos. */
    private function seguro(string $texto, string ...$segredos): string
    {
        foreach (array_filter([$this->conexao->api_key, ...$segredos]) as $segredo) {
            $texto = str_replace($segredo, '[REDIGIDO]', $texto);
        }

        return mb_substr($texto, 0, 500);
    }
}

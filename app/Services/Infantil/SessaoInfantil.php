<?php

namespace App\Services\Infantil;

use App\Models\Crianca;
use App\Models\CriancaResponsavel;
use App\Models\InfantilChamado;
use App\Models\InfantilCheckin;
use App\Models\InfantilSala;
use App\Models\InfantilSessao;
use App\Models\User;
use App\Models\WhatsAppConexao;
use App\Services\WhatsApp\EnfileirarWhatsApp;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Crianca so sai com quem pode retira-la. Todo veredito de saida passa por aqui. */
class SessaoInfantil
{
    /** Sem letras que se confundem no papel: 0/O, 1/I/L. */
    private const ALFABETO = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private const TENTATIVAS = 5;

    private const TEXTO_DO_CHAMADO = 'Olá! Pedimos que venha até o Departamento Infantil, por favor.';

    public function __construct(
        private readonly CredencialDoResponsavel $credencial,
        private readonly EnfileirarWhatsApp $whatsapp,
    ) {}

    public function hoje(): string
    {
        return now('America/Cuiaba')->toDateString();
    }

    public function salaSugerida(Crianca $crianca, int $congregacaoId, string $data): ?InfantilSala
    {
        $idade = $crianca->idadeEm($data);

        return $idade === null ? null : InfantilSala::query()
            ->where('congregacao_id', $congregacaoId)
            ->where('ativa', true)
            ->where('idade_minima', '<=', $idade)
            ->where('idade_maxima', '>=', $idade)
            ->orderBy('idade_minima')
            ->first();
    }

    public function ocupacao(InfantilSessao $sessao, int $salaId): int
    {
        return $sessao->checkins()->where('sala_id', $salaId)->whereNull('checkout_em')->count();
    }

    /**
     * Devolve o codigo uma vez so. No banco fica o hash.
     *
     * @return array{checkin: InfantilCheckin, codigo: string}
     */
    public function checkin(InfantilSessao $sessao, Crianca $crianca, InfantilSala $sala, ?int $responsavelId, bool $atendimentoDoDia, User $operador): array
    {
        if ($sessao->status !== 'aberta') {
            throw $this->erro('checkin', 'Esta sessão já foi encerrada.');
        }

        if (! $crianca->completa() && ! $atendimentoDoDia) {
            throw $this->erro('consentimento', 'Sem autorização de um responsável. Confirme o atendimento do dia.');
        }

        return DB::transaction(function () use ($sessao, $crianca, $sala, $responsavelId, $atendimentoDoDia, $operador): array {
            if ($sessao->checkins()->where('crianca_id', $crianca->id)->lockForUpdate()->exists()) {
                throw $this->erro('checkin', 'Esta criança já passou pelo check-in nesta sessão.');
            }

            $codigo = $this->novoCodigo();

            $checkin = InfantilCheckin::create([
                'sessao_id' => $sessao->id,
                'crianca_id' => $crianca->id,
                'sala_id' => $sala->id,
                'responsavel_entrada_id' => $responsavelId,
                'checkin_em' => now(),
                'checkin_por' => $operador->id,
                'codigo_retirada' => 'pendente',
                'sem_consentimento' => ! $crianca->completa() && $atendimentoDoDia,
            ]);

            $checkin->update(['codigo_retirada' => $this->hash($checkin, $codigo)]);

            return ['checkin' => $checkin, 'codigo' => $codigo];
        });
    }

    /**
     * Veredito pronto para a tela. Recusa nunca tem atalho.
     *
     * @return array{veredito: string, titulo: string, detalhe: string|null}
     */
    public function retirar(InfantilCheckin $checkin, ?string $qr, ?string $codigo, ?int $responsavelId, User $operador): array
    {
        return DB::transaction(function () use ($checkin, $qr, $codigo, $responsavelId, $operador): array {
            $atual = InfantilCheckin::query()->lockForUpdate()->whereKey($checkin->id)->sole();

            if ($atual->checkout_em !== null) {
                return $this->recusa('Esta criança já saiu.');
            }

            $responsavel = filled($qr)
                ? $this->peloQr($atual, (string) $qr)
                : $this->peloCodigo($atual, (string) $codigo, $responsavelId);

            if (is_array($responsavel)) {
                return $responsavel;
            }

            $atual->update(['checkout_em' => now(), 'checkout_por' => $operador->id, 'retirado_por_id' => $responsavel->id]);

            return ['veredito' => 'liberado', 'titulo' => 'Retirada liberada', 'detalhe' => $responsavel->nomeExibido()];
        });
    }

    /** Sem codigo: outro operador, com a permissao, confirma com a propria senha. */
    public function retiradaExcepcional(InfantilCheckin $checkin, string $motivo, string $email, string $senha, ?int $responsavelId, User $operador): void
    {
        $segundo = User::query()->where('email', $email)->where('ativo', true)->first();

        if ($segundo === null || ! Hash::check($senha, $segundo->password)) {
            throw $this->erro('senha', 'Não foi possível confirmar o segundo operador.');
        }

        if ($segundo->id === $operador->id) {
            throw $this->erro('email', 'A confirmação precisa ser de outra pessoa.');
        }

        if (! $segundo->can('infantil.excepcional')) {
            throw $this->erro('email', 'Esta pessoa não pode autorizar a retirada.');
        }

        if ($checkin->checkout_em !== null) {
            throw $this->erro('checkin', 'Esta criança já saiu.');
        }

        $checkin->update([
            'checkout_em' => now(),
            'checkout_por' => $operador->id,
            'retirado_por_id' => $responsavelId,
            'retirada_excepcional_motivo' => $motivo,
            'retirada_excepcional_por' => $segundo->id,
        ]);

        activity('infantil')
            ->performedOn($checkin)
            ->causedBy($operador)
            ->withProperties(['autorizado_por' => $segundo->id, 'motivo' => $motivo])
            ->log('Retirada excepcional');
    }

    public function encerrar(InfantilSessao $sessao): void
    {
        $pendentes = $sessao->checkins()->whereNull('checkout_em')->with('crianca:id,nome')->get();

        if ($pendentes->isNotEmpty()) {
            throw $this->erro('sessao', 'Ainda há crianças sem check-out: '.$pendentes->map(fn (InfantilCheckin $c) => $c->crianca?->primeiroNome())->implode(', ').'.');
        }

        $sessao->update(['status' => 'encerrada']);
    }

    /** @return array{telefone: string|null, nome: string|null, whatsapp: bool} */
    public function chamar(InfantilCheckin $checkin, User $operador): array
    {
        $responsavel = CriancaResponsavel::query()
            ->where('crianca_id', $checkin->crianca_id)
            ->orderByDesc('principal')
            ->orderBy('id')
            ->first();

        $telefone = $responsavel?->telefoneExibido();
        $conexao = WhatsAppConexao::principal();
        $enviado = $conexao !== null && $this->whatsapp->enfileirar($conexao, $telefone, self::TEXTO_DO_CHAMADO, $responsavel?->membro) !== null;

        InfantilChamado::create([
            'checkin_id' => $checkin->id,
            'responsavel_id' => $responsavel?->id,
            'chamado_por' => $operador->id,
            'whatsapp_enviado' => $enviado,
        ]);

        return ['telefone' => $telefone, 'nome' => $responsavel?->nomeExibido(), 'whatsapp' => $enviado];
    }

    public function etiqueta(InfantilCheckin $checkin, string $codigo): string
    {
        $checkin->loadMissing(['crianca:id,nome', 'sala:id,nome']);

        return Pdf::loadView('pdf.etiqueta-infantil', [
            'nome' => $checkin->crianca?->primeiroNome(),
            'sala' => $checkin->sala?->nome,
            'codigo' => $codigo,
        ])->setPaper([0, 0, 283, 200])->output();
    }

    /** @return CriancaResponsavel|array{veredito: string, titulo: string, detalhe: string|null} */
    private function peloQr(InfantilCheckin $checkin, string $qr): CriancaResponsavel|array
    {
        $membroId = $this->credencial->conferir($qr);

        if ($membroId === null) {
            return $this->recusa('QR inválido.');
        }

        $responsavel = CriancaResponsavel::query()
            ->where('crianca_id', $checkin->crianca_id)
            ->where('membro_id', $membroId)
            ->first();

        return $responsavel?->pode_retirar === true ? $responsavel : $this->recusa('Esta pessoa não pode retirar a criança.');
    }

    /** @return CriancaResponsavel|array{veredito: string, titulo: string, detalhe: string|null} */
    private function peloCodigo(InfantilCheckin $checkin, string $codigo, ?int $responsavelId): CriancaResponsavel|array
    {
        if ($checkin->tentativas_codigo >= self::TENTATIVAS) {
            return $this->recusa('Tentativas esgotadas para esta criança.');
        }

        if (! hash_equals($checkin->codigo_retirada, $this->hash($checkin, strtoupper(trim($codigo))))) {
            $checkin->increment('tentativas_codigo');

            return $this->recusa('Código errado.');
        }

        $responsavel = $responsavelId === null ? null : CriancaResponsavel::query()
            ->where('crianca_id', $checkin->crianca_id)
            ->whereKey($responsavelId)
            ->first();

        return $responsavel?->pode_retirar === true ? $responsavel : $this->recusa('Esta pessoa não pode retirar a criança.');
    }

    /** @return array{veredito: string, titulo: string, detalhe: string} */
    private function recusa(string $titulo): array
    {
        return ['veredito' => 'recusado', 'titulo' => $titulo, 'detalhe' => 'Não libere. Chame o líder do Kids.'];
    }

    private function novoCodigo(): string
    {
        $codigo = '';

        for ($i = 0; $i < 4; $i++) {
            $codigo .= self::ALFABETO[random_int(0, strlen(self::ALFABETO) - 1)];
        }

        return $codigo;
    }

    private function hash(InfantilCheckin $checkin, string $codigo): string
    {
        return hash_hmac('sha256', "{$checkin->id}|{$codigo}", (string) config('app.key'));
    }

    private function erro(string $campo, string $mensagem): ValidationException
    {
        return ValidationException::withMessages([$campo => $mensagem]);
    }
}

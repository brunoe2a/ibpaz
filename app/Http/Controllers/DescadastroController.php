<?php

namespace App\Http\Controllers;

use App\Models\Membro;
use App\Models\Visitante;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Response;

/**
 * Sair da lista sem login. O link e assinado, e a pagina pede um clique porque leitor
 * de e-mail abre links sozinho. O POST assinado atende tambem o `List-Unsubscribe-Post`.
 */
class DescadastroController extends Controller
{
    public function mostrar(Request $request, string $tipo, int $id): Response
    {
        $this->pessoa($tipo, $id);

        return inertia('Publico/Descadastro', [
            'url' => URL::signedRoute('descadastro.confirmar', ['tipo' => $tipo, 'id' => $id]),
            'concluido' => $request->boolean('feito'),
        ]);
    }

    public function confirmar(string $tipo, int $id): RedirectResponse
    {
        $pessoa = $this->pessoa($tipo, $id);

        if ($pessoa->email_optout_em === null) {
            $pessoa->forceFill(['email_optout_em' => now()])->save();
        }

        return redirect()->to(URL::signedRoute('descadastro.mostrar', ['tipo' => $tipo, 'id' => $id, 'feito' => 1]));
    }

    private function pessoa(string $tipo, int $id): Membro|Visitante
    {
        return ($tipo === 'membro' ? Membro::query() : Visitante::query())->findOrFail($id);
    }
}

<?php

use App\Http\Controllers\AgendaController;
use App\Http\Controllers\AlbumController;
use App\Http\Controllers\AvisoController;
use App\Http\Controllers\BatismoController;
use App\Http\Controllers\CalendarioController;
use App\Http\Controllers\CampanhaController;
use App\Http\Controllers\ComunicacaoController;
use App\Http\Controllers\CongregacaoController;
use App\Http\Controllers\CozinhaController;
use App\Http\Controllers\DepartamentoController;
use App\Http\Controllers\Ebd\EbdController;
use App\Http\Controllers\EventoController;
use App\Http\Controllers\Financeiro\CadastrosController;
use App\Http\Controllers\Financeiro\ConciliacaoController;
use App\Http\Controllers\Financeiro\ContagemController;
use App\Http\Controllers\Financeiro\ContaPagarController;
use App\Http\Controllers\Financeiro\ContribuicaoController;
use App\Http\Controllers\Financeiro\ContribuicaoOnlineController;
use App\Http\Controllers\Financeiro\ExportacaoController;
use App\Http\Controllers\Financeiro\FechamentoController;
use App\Http\Controllers\Financeiro\LancamentoController;
use App\Http\Controllers\Financeiro\OrcamentoController;
use App\Http\Controllers\Financeiro\PainelController;
use App\Http\Controllers\Financeiro\RelatorioFinanceiroController;
use App\Http\Controllers\Gabinete\GabineteController;
use App\Http\Controllers\Gabinete\SecretariaGabineteController;
use App\Http\Controllers\Gabinete\TransferenciaGabineteController;
use App\Http\Controllers\Infantil\CriancaController;
use App\Http\Controllers\Infantil\RelatorioInfantilController;
use App\Http\Controllers\Infantil\SalaController;
use App\Http\Controllers\Infantil\SessaoController;
use App\Http\Controllers\ManutencaoController;
use App\Http\Controllers\MembroController;
use App\Http\Controllers\Patrimonio\BemController;
use App\Http\Controllers\Patrimonio\CategoriaPatrimonioController;
use App\Http\Controllers\Patrimonio\InventarioController;
use App\Http\Controllers\Patrimonio\RelatorioPatrimonioController;
use App\Http\Controllers\Patrimonio\TombamentoController;
use App\Http\Controllers\PessoaController;
use App\Http\Controllers\Pg\PessoasController;
use App\Http\Controllers\Pg\PgController;
use App\Http\Controllers\Pg\RegioesController;
use App\Http\Controllers\Pg\RelatoriosController;
use App\Http\Controllers\Pg\TemasController;
use App\Http\Controllers\PortalContribuicaoController;
use App\Http\Controllers\PortalEbdController;
use App\Http\Controllers\PortalFilhosController;
use App\Http\Controllers\PortalGabineteController;
use App\Http\Controllers\PortalMembroController;
use App\Http\Controllers\PortalPgController;
use App\Http\Controllers\PortariaController;
use App\Http\Controllers\PreCadastroController;
use App\Http\Controllers\RecadoController;
use App\Http\Controllers\ReconhecimentoFacialController;
use App\Http\Controllers\RelatorioController;
use App\Http\Controllers\Site\BannerController;
use App\Http\Controllers\Site\ConfiguracaoController;
use App\Http\Controllers\Site\LiderController;
use App\Http\Controllers\Site\TokenController;
use App\Http\Controllers\TarefaController;
use App\Http\Controllers\TransferenciaController;
use App\Http\Controllers\TurmaBatismoController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\VisitanteController;
use App\Http\Controllers\WhatsAppConexaoController;
use App\Services\FotosDoAlbum;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rotas dos modulos do IBPaz
|--------------------------------------------------------------------------
|
| Cada modulo fica em um grupo com o middleware de permissao correspondente.
| A regra e sempre a mesma: `permission:{modulo}.{acao}` na rota, nunca so na
| tela — o `auth.can` do Inertia esconde botoes, ele nao protege nada.
|
| O `throttle:escrita` (120/min por usuario) vale para o modulo inteiro; os
| relatorios levam um teto proprio, mais baixo, porque montam PDF na memoria.
| Os limites estao em FortifyServiceProvider::configureRateLimiting().
|
*/

Route::middleware(['noindex', 'auth', 'verified', 'usuario.ativo', 'throttle:escrita'])->group(function (): void {
    // -------------------------------------------------------------- Relatorios
    // O conselho fiscal chega a central so pelos relatorios financeiros.
    Route::get('relatorios', [RelatorioController::class, 'index'])
        ->middleware('permission:relatorios.visualizar|financeiro.visualizar')
        ->name('relatorios.index');

    Route::prefix('relatorios')->name('relatorios.')
        ->middleware(['permission:relatorios.visualizar', 'throttle:relatorios'])
        ->group(function (): void {
            Route::get('membros/excel', [RelatorioController::class, 'membrosExcel'])
                ->name('membros.excel');
            Route::get('membros/aniversariantes', [RelatorioController::class, 'aniversariantes'])
                ->name('membros.aniversariantes');
            Route::get('membros/por-departamento', [RelatorioController::class, 'membrosPorDepartamento'])
                ->name('membros.por-departamento');
            Route::get('membros/sem-departamento', [RelatorioController::class, 'membrosSemDepartamento'])
                ->name('membros.sem-departamento');
            Route::get('membros/entradas-e-saidas', [RelatorioController::class, 'entradasESaidas'])
                ->name('membros.entradas-e-saidas');

            Route::get('batismo/turmas', [RelatorioController::class, 'turmasDeBatismo'])
                ->name('batismo.turmas');
            Route::get('batismo/batizados', [RelatorioController::class, 'batizadosPorPeriodo'])
                ->name('batismo.batizados');

            Route::get('manutencao/por-setor', [RelatorioController::class, 'chamadosPorSetor'])
                ->name('manutencao.por-setor');

            Route::get('eventos/consolidado', [RelatorioController::class, 'consolidadoDeEventos'])
                ->name('eventos.consolidado');
        });

    // -------------------------------------------------------------------- Site
    // Conteudo que a API publica entrega ao site institucional. A congregacao
    // aberta vem de `?congregacao=` e e validada no controller.
    Route::prefix('site')->name('site.')->group(function (): void {
        Route::get('configuracao', [ConfiguracaoController::class, 'edit'])
            ->middleware('permission:site.visualizar')
            ->name('configuracao.edit');
        Route::put('configuracao', [ConfiguracaoController::class, 'update'])
            ->middleware('permission:site.editar')
            ->name('configuracao.update');

        Route::get('banners', [BannerController::class, 'index'])
            ->middleware('permission:site.visualizar')
            ->name('banners.index');
        Route::post('banners', [BannerController::class, 'store'])
            ->middleware('permission:site.cadastrar')
            ->name('banners.store');
        Route::put('banners/{banner}', [BannerController::class, 'update'])
            ->whereNumber('banner')
            ->middleware('permission:site.editar')
            ->name('banners.update');
        Route::delete('banners/{banner}', [BannerController::class, 'destroy'])
            ->whereNumber('banner')
            ->middleware('permission:site.deletar')
            ->name('banners.destroy');

        Route::get('lideranca', [LiderController::class, 'index'])
            ->middleware('permission:site.visualizar')
            ->name('lideranca.index');
        Route::post('lideranca', [LiderController::class, 'store'])
            ->middleware('permission:site.cadastrar')
            ->name('lideranca.store');
        Route::put('lideranca/{lider}', [LiderController::class, 'update'])
            ->whereNumber('lider')
            ->middleware('permission:site.editar')
            ->name('lideranca.update');
        Route::delete('lideranca/{lider}', [LiderController::class, 'destroy'])
            ->whereNumber('lider')
            ->middleware('permission:site.deletar')
            ->name('lideranca.destroy');

        Route::post('tokens', [TokenController::class, 'store'])
            ->middleware('permission:site.editar')
            ->name('tokens.store');
        Route::post('tokens/{token}/revogar', [TokenController::class, 'revogar'])
            ->whereNumber('token')
            ->middleware('permission:site.editar')
            ->name('tokens.revogar');
    });

    // ----------------------------------------------------------------- Usuarios
    Route::prefix('usuarios')->name('usuarios.')->group(function (): void {
        Route::get('/', [UsuarioController::class, 'index'])
            ->middleware('permission:usuarios.visualizar')
            ->name('index');

        Route::post('/', [UsuarioController::class, 'store'])
            ->middleware('permission:usuarios.cadastrar')
            ->name('store');

        Route::put('{usuario}', [UsuarioController::class, 'update'])
            ->middleware('permission:usuarios.editar')
            ->name('update');

        Route::post('{usuario}/status', [UsuarioController::class, 'alternarStatus'])
            ->middleware('permission:usuarios.editar')
            ->name('status');

        Route::post('{usuario}/redefinir-senha', [UsuarioController::class, 'redefinirSenha'])
            ->middleware('permission:usuarios.editar')
            ->name('redefinir-senha');

        Route::delete('{usuario}', [UsuarioController::class, 'destroy'])
            ->middleware('permission:usuarios.deletar')
            ->name('destroy');
    });

    // ------------------------------------------------------------ Congregacoes
    Route::prefix('congregacoes')->name('congregacoes.')->group(function (): void {
        Route::get('/', [CongregacaoController::class, 'index'])
            ->middleware('permission:congregacoes.visualizar')
            ->name('index');

        Route::post('/', [CongregacaoController::class, 'store'])
            ->middleware('permission:congregacoes.cadastrar')
            ->name('store');

        Route::put('{congregacao}', [CongregacaoController::class, 'update'])
            ->middleware('permission:congregacoes.editar')
            ->name('update');

        Route::delete('{congregacao}', [CongregacaoController::class, 'destroy'])
            ->middleware('permission:congregacoes.deletar')
            ->name('destroy');
    });

    // ----------------------------------------------------------------- Membros
    Route::prefix('membros')->name('membros.')->group(function (): void {
        Route::get('/', [MembroController::class, 'index'])
            ->middleware('permission:membros.visualizar')
            ->name('index');

        Route::get('exportar', [MembroController::class, 'exportarExcel'])
            ->middleware('permission:membros.visualizar')
            ->name('exportar');

        Route::get('novo', [MembroController::class, 'create'])
            ->middleware('permission:membros.cadastrar')
            ->name('create');

        Route::post('/', [MembroController::class, 'store'])
            ->middleware('permission:membros.cadastrar')
            ->name('store');

        Route::get('{membro}', [MembroController::class, 'show'])
            ->middleware('permission:membros.visualizar')
            ->name('show');

        Route::get('{membro}/ficha', [MembroController::class, 'fichaPdf'])
            ->middleware('permission:membros.visualizar')
            ->name('ficha');

        Route::get('{membro}/editar', [MembroController::class, 'edit'])
            ->middleware('permission:membros.editar')
            ->name('edit');

        Route::put('{membro}', [MembroController::class, 'update'])
            ->middleware('permission:membros.editar')
            ->name('update');

        Route::post('{membro}/status', [MembroController::class, 'alterarStatus'])
            ->middleware('permission:membros.editar')
            ->name('status');

        Route::post('{membro}/portal', [MembroController::class, 'liberarPortal'])
            ->middleware('permission:membros.editar')
            ->name('portal');

        Route::post('{membro}/reconhecimento-facial', [ReconhecimentoFacialController::class, 'registrarConsentimento'])
            ->middleware('permission:membros.editar')
            ->name('reconhecimento-facial');

        Route::delete('{membro}', [MembroController::class, 'destroy'])
            ->middleware('permission:membros.deletar')
            ->name('destroy');
    });

    // ------------------------------------------------------------ Pre-cadastro
    Route::prefix('pre-cadastros')->name('pre-cadastros.')->group(function (): void {
        Route::get('/', [PreCadastroController::class, 'index'])
            ->middleware('permission:pre-cadastros.visualizar')
            ->name('index');

        // `{preCadastro}/foto` perto de `{preCadastro}` (o show) e por
        // leitura, nao por precisar vir antes. Diferente do par
        // `lote/aprovar`/`{preCadastro}/aprovar` logo abaixo — as duas URIs
        // de dois segmentos, onde a ordem de fato decide qual delas casa
        // "lote" —, aqui o show e uma URI de UM segmento
        // (`/pre-cadastros/{preCadastro}`) e esta e de DOIS
        // (`/pre-cadastros/{preCadastro}/foto`): o padrao padrao do
        // parametro de rota do Laravel exclui `/`, entao o show nunca
        // casaria com `5/foto`, em qualquer ordem de registro.
        Route::get('{preCadastro}/foto', [PreCadastroController::class, 'foto'])
            ->middleware('permission:pre-cadastros.visualizar')
            ->name('foto');

        Route::get('{preCadastro}', [PreCadastroController::class, 'show'])
            ->middleware('permission:pre-cadastros.visualizar')
            ->name('show');

        // `lote/aprovar` antes de `{preCadastro}/aprovar`: invertido, o
        // Laravel casaria "lote" como se fosse o parametro {preCadastro} e a
        // rota de lote nunca seria alcancada.
        Route::post('lote/aprovar', [PreCadastroController::class, 'lote'])
            ->middleware('permission:pre-cadastros.editar')
            ->name('lote');

        Route::post('{preCadastro}/aprovar', [PreCadastroController::class, 'aprovar'])
            ->middleware('permission:pre-cadastros.editar')
            ->name('aprovar');

        Route::post('{preCadastro}/recusar', [PreCadastroController::class, 'recusar'])
            ->middleware('permission:pre-cadastros.editar')
            ->name('recusar');
    });

    // ----------------------------------------------------------------- Batismo
    Route::prefix('batismo')->name('batismo.')->group(function (): void {
        Route::get('/', [BatismoController::class, 'index'])
            ->middleware('permission:batismo.visualizar')
            ->name('index');

        Route::get('novo', [BatismoController::class, 'create'])
            ->middleware('permission:batismo.cadastrar')
            ->name('create');

        Route::post('/', [BatismoController::class, 'store'])
            ->middleware('permission:batismo.cadastrar')
            ->name('store');

        Route::get('{candidato}/editar', [BatismoController::class, 'edit'])
            ->middleware('permission:batismo.editar')
            ->name('edit');

        Route::get('{candidato}/ficha', [BatismoController::class, 'fichaPdf'])
            ->middleware('permission:batismo.visualizar')
            ->name('ficha');

        Route::put('{candidato}', [BatismoController::class, 'update'])
            ->middleware('permission:batismo.editar')
            ->name('update');

        Route::post('{candidato}/registrar', [BatismoController::class, 'registrar'])
            ->middleware('permission:batismo.editar')
            ->name('registrar');

        Route::delete('{candidato}', [BatismoController::class, 'destroy'])
            ->middleware('permission:batismo.deletar')
            ->name('destroy');
    });

    // ------------------------------------------------------ Turmas de batismo
    Route::prefix('turmas-batismo')->name('turmas-batismo.')->group(function (): void {
        Route::post('/', [TurmaBatismoController::class, 'store'])
            ->middleware('permission:batismo.cadastrar')
            ->name('store');

        Route::get('{turma}', [TurmaBatismoController::class, 'show'])
            ->middleware('permission:batismo.visualizar')
            ->name('show');

        Route::put('{turma}', [TurmaBatismoController::class, 'update'])
            ->middleware('permission:batismo.editar')
            ->name('update');

        Route::delete('{turma}', [TurmaBatismoController::class, 'destroy'])
            ->middleware('permission:batismo.deletar')
            ->name('destroy');

        Route::post('{turma}/aulas', [TurmaBatismoController::class, 'guardarAula'])
            ->middleware('permission:batismo.editar')
            ->name('aulas.store');

        Route::delete('{turma}/aulas/{aula}', [TurmaBatismoController::class, 'removerAula'])
            ->middleware('permission:batismo.editar')
            ->name('aulas.destroy');

        Route::post('{turma}/aulas/{aula}/chamada', [TurmaBatismoController::class, 'registrarChamada'])
            ->middleware('permission:batismo.editar')
            ->name('chamada');

        Route::post('{turma}/batizar', [TurmaBatismoController::class, 'batizarEmLote'])
            ->middleware('permission:batismo.editar')
            ->name('batizar');
    });

    // ---------------------------------------------------------- Transferencias
    Route::prefix('transferencias')->name('transferencias.')->group(function (): void {
        Route::get('/', [TransferenciaController::class, 'index'])
            ->middleware('permission:transferencias.visualizar')
            ->name('index');

        Route::post('membros/{membro}/saida', [TransferenciaController::class, 'registrarSaida'])
            ->middleware('permission:transferencias.cadastrar')
            ->name('saida');

        Route::get('{transferencia}/carta', [TransferenciaController::class, 'carta'])
            ->middleware('permission:transferencias.visualizar')
            ->name('carta');
    });

    // ----------------------------------------------------------- Departamentos
    Route::prefix('departamentos')->name('departamentos.')->group(function (): void {
        Route::get('/', [DepartamentoController::class, 'index'])
            ->middleware('permission:departamentos.visualizar')
            ->name('index');

        Route::post('/', [DepartamentoController::class, 'store'])
            ->middleware('permission:departamentos.cadastrar')
            ->name('store');

        Route::get('{departamento}', [DepartamentoController::class, 'show'])
            ->middleware('permission:departamentos.visualizar')
            ->name('show');

        Route::get('{departamento}/exportar', [DepartamentoController::class, 'exportarParticipantes'])
            ->middleware('permission:departamentos.visualizar')
            ->name('exportar');

        Route::put('{departamento}', [DepartamentoController::class, 'update'])
            ->middleware('permission:departamentos.editar')
            ->name('update');

        Route::put('{departamento}/site', [DepartamentoController::class, 'atualizarVitrine'])
            ->middleware('permission:departamentos.editar')
            ->name('site');

        Route::post('{departamento}/participantes', [DepartamentoController::class, 'adicionarParticipante'])
            ->middleware('permission:departamentos.editar')
            ->name('participantes.store');

        Route::post('{departamento}/participantes/{participante}/saida', [DepartamentoController::class, 'registrarSaida'])
            ->middleware('permission:departamentos.editar')
            ->name('participantes.saida');

        Route::delete('{departamento}', [DepartamentoController::class, 'destroy'])
            ->middleware('permission:departamentos.deletar')
            ->name('destroy');
    });

    // -------------------------------------------------------------- Manutencao
    Route::prefix('manutencao')->name('manutencao.')->group(function (): void {
        Route::get('/', [ManutencaoController::class, 'index'])
            ->middleware('permission:manutencao.visualizar')
            ->name('index');

        Route::get('exportar', [ManutencaoController::class, 'exportar'])
            ->middleware('permission:manutencao.visualizar')
            ->name('exportar');

        Route::post('/', [ManutencaoController::class, 'store'])
            ->middleware('permission:manutencao.cadastrar')
            ->name('store');

        // Setores antes de `{chamado}` para o prefixo nao virar id de chamado.
        Route::post('setores', [ManutencaoController::class, 'guardarSetor'])
            ->middleware('permission:manutencao.cadastrar')
            ->name('setores.store');

        Route::put('setores/{setor}', [ManutencaoController::class, 'atualizarSetor'])
            ->middleware('permission:manutencao.editar')
            ->name('setores.update');

        Route::delete('setores/{setor}', [ManutencaoController::class, 'removerSetor'])
            ->middleware('permission:manutencao.deletar')
            ->name('setores.destroy');

        Route::get('{chamado}', [ManutencaoController::class, 'show'])
            ->middleware('permission:manutencao.visualizar')
            ->name('show');

        Route::put('{chamado}', [ManutencaoController::class, 'update'])
            ->middleware('permission:manutencao.editar')
            ->name('update');

        Route::post('{chamado}/mover', [ManutencaoController::class, 'mover'])
            ->middleware('permission:manutencao.editar')
            ->name('mover');

        Route::post('{chamado}/anexos', [ManutencaoController::class, 'anexarFotos'])
            ->middleware('permission:manutencao.editar')
            ->name('anexos.store');

        Route::delete('{chamado}/anexos/{anexo}', [ManutencaoController::class, 'removerAnexo'])
            ->middleware('permission:manutencao.editar')
            ->name('anexos.destroy');

        Route::delete('{chamado}', [ManutencaoController::class, 'destroy'])
            ->middleware('permission:manutencao.deletar')
            ->name('destroy');
    });

    // ----------------------------------------------------------------- Cozinha
    Route::prefix('cozinha')->name('cozinha.')->group(function (): void {
        Route::get('/', [CozinhaController::class, 'index'])
            ->middleware('permission:cozinha.visualizar')
            ->name('index');

        Route::get('pdf', [CozinhaController::class, 'pdfDoMes'])
            ->middleware('permission:cozinha.visualizar')
            ->name('pdf');

        Route::get('departamentos/{departamento}/equipe', [CozinhaController::class, 'sugerirEquipe'])
            ->middleware('permission:cozinha.visualizar')
            ->name('sugestao-equipe');

        Route::post('/', [CozinhaController::class, 'store'])
            ->middleware('permission:cozinha.cadastrar')
            ->name('store');

        Route::put('{escala}', [CozinhaController::class, 'update'])
            ->middleware('permission:cozinha.editar')
            ->name('update');

        Route::delete('{escala}', [CozinhaController::class, 'destroy'])
            ->middleware('permission:cozinha.deletar')
            ->name('destroy');
    });

    // -------------------------------------------------------------- Calendario
    Route::prefix('calendario')->name('calendario.')->group(function (): void {
        Route::get('/', [CalendarioController::class, 'index'])
            ->middleware('permission:calendario.visualizar')
            ->name('index');

        Route::get('pdf', [CalendarioController::class, 'pdf'])
            ->middleware('permission:calendario.visualizar')
            ->name('pdf');

        Route::post('/', [CalendarioController::class, 'store'])
            ->middleware('permission:calendario.cadastrar')
            ->name('store');

        Route::put('{programacao}', [CalendarioController::class, 'update'])
            ->middleware('permission:calendario.editar')
            ->name('update');

        Route::delete('{programacao}', [CalendarioController::class, 'destroy'])
            ->middleware('permission:calendario.deletar')
            ->name('destroy');
    });

    // ---------------------------------------------------------------- Portaria
    Route::prefix('portaria')->name('portaria.')->group(function (): void {
        Route::get('/', [PortariaController::class, 'index'])
            ->middleware('permission:portaria.visualizar')
            ->name('index');

        Route::get('{evento}', [PortariaController::class, 'show'])
            ->middleware('permission:portaria.visualizar')
            ->name('show');

        Route::post('{evento}/validar', [PortariaController::class, 'validar'])
            ->middleware('permission:portaria.cadastrar')
            ->name('validar');

        Route::post('{evento}/inscricoes/{inscricao}/entrada', [PortariaController::class, 'registrar'])
            ->middleware('permission:portaria.cadastrar')
            ->name('registrar');
    });

    // ----------------------------------------------------------------- Galeria
    // As rotas de arquivo e de envio trocam o limite de escrita por um próprio:
    // uma página de álbum pede dezenas de miniaturas de uma vez, e cada foto da
    // fila gera dois POSTs. Com o teto de 120/min, a tela travaria sozinha.
    Route::prefix('albuns')->name('albuns.')->group(function (): void {
        Route::get('/', [AlbumController::class, 'index'])
            ->middleware('permission:galeria.visualizar')
            ->name('index');

        Route::post('/', [AlbumController::class, 'store'])
            ->middleware('permission:galeria.cadastrar')
            ->name('store');

        Route::get('{album}', [AlbumController::class, 'show'])
            ->middleware('permission:galeria.visualizar')
            ->name('show');

        Route::put('{album}', [AlbumController::class, 'update'])
            ->middleware('permission:galeria.editar')
            ->name('update');

        Route::delete('{album}', [AlbumController::class, 'destroy'])
            ->middleware('permission:galeria.deletar')
            ->name('destroy');

        Route::post('{album}/sugestoes/confirmar', [AlbumController::class, 'confirmarSugestoes'])
            ->middleware('permission:galeria.editar')
            ->name('sugestoes.confirmar');

        Route::post('{album}/fotos', [AlbumController::class, 'enviarFoto'])
            ->withoutMiddleware('throttle:escrita')
            ->middleware(['permission:galeria.cadastrar', 'throttle:galeria'])
            ->name('fotos.store');

        Route::scopeBindings()->prefix('{album}/fotos/{foto}')->name('fotos.')->group(function (): void {
            Route::get('arquivo/{tamanho}', [AlbumController::class, 'arquivo'])
                ->whereIn('tamanho', FotosDoAlbum::TAMANHOS)
                ->withoutMiddleware('throttle:escrita')
                ->middleware(['permission:galeria.visualizar', 'throttle:galeria'])
                ->name('arquivo');

            Route::post('rostos', [AlbumController::class, 'analisarRostos'])
                ->withoutMiddleware('throttle:escrita')
                ->middleware(['permission:galeria.cadastrar', 'throttle:galeria'])
                ->name('rostos');

            Route::post('capa', [AlbumController::class, 'definirCapa'])
                ->middleware('permission:galeria.editar')
                ->name('capa');

            Route::post('vinculos', [AlbumController::class, 'marcarMembro'])
                ->middleware('permission:galeria.editar')
                ->name('vinculos.store');

            Route::patch('vinculos/{vinculo}', [AlbumController::class, 'revisarVinculo'])
                ->middleware('permission:galeria.editar')
                ->name('vinculos.update');

            Route::delete('/', [AlbumController::class, 'removerFoto'])
                ->middleware('permission:galeria.deletar')
                ->name('destroy');
        });
    });

    // ---------------------------------------------------- Reconhecimento facial
    Route::prefix('reconhecimento-facial')->name('reconhecimento-facial.')
        ->middleware('permission:galeria.editar')
        ->group(function (): void {
            Route::get('/', [ReconhecimentoFacialController::class, 'index'])->name('index');
            Route::get('membros/{membro}/foto', [ReconhecimentoFacialController::class, 'foto'])
                ->withoutMiddleware('throttle:escrita')
                ->middleware('throttle:galeria')
                ->name('foto');
            Route::post('membros/{membro}/rosto', [ReconhecimentoFacialController::class, 'guardarRosto'])
                ->withoutMiddleware('throttle:escrita')
                ->middleware('throttle:galeria')
                ->name('rosto');
        });

    // ---------------------------------------------------------- Portal do membro
    // ---------------------------------------------------- Comunicacao
    Route::get('avisos', [AvisoController::class, 'index'])->name('avisos.index');
    Route::delete('avisos/lidos', [AvisoController::class, 'limpar'])->name('avisos.limpar');

    Route::prefix('comunicacao')->group(function (): void {
        Route::post('imagens', [ComunicacaoController::class, 'enviarImagem'])
            ->middleware('permission:comunicacao.cadastrar|comunicacao.editar')
            ->name('comunicacao.imagens.store');

        Route::get('aniversariantes', [ComunicacaoController::class, 'aniversariantes'])
            ->middleware('permission:comunicacao.visualizar')
            ->name('comunicacao.aniversariantes');

        Route::get('configuracoes', [ComunicacaoController::class, 'configuracoes'])
            ->middleware('permission:comunicacao.editar')
            ->name('comunicacao.configuracoes');

        Route::put('configuracoes', [ComunicacaoController::class, 'salvarConfiguracoes'])
            ->middleware('permission:comunicacao.editar')
            ->name('comunicacao.configuracoes.salvar');

        Route::prefix('campanhas')->name('campanhas.')->group(function (): void {
            Route::get('/', [CampanhaController::class, 'index'])
                ->middleware('permission:comunicacao.visualizar')->name('index');
            Route::get('nova', [CampanhaController::class, 'create'])
                ->middleware('permission:comunicacao.cadastrar')->name('create');
            Route::post('resumo', [CampanhaController::class, 'resumo'])
                ->middleware('permission:comunicacao.cadastrar')->name('resumo');
            Route::post('/', [CampanhaController::class, 'store'])
                ->middleware('permission:comunicacao.cadastrar')->name('store');
            Route::get('{campanha}', [CampanhaController::class, 'show'])
                ->middleware('permission:comunicacao.visualizar')->name('show');
            Route::get('{campanha}/editar', [CampanhaController::class, 'edit'])
                ->middleware('permission:comunicacao.editar')->name('edit');
            Route::put('{campanha}', [CampanhaController::class, 'update'])
                ->middleware('permission:comunicacao.editar')->name('update');
            Route::post('{campanha}/teste', [CampanhaController::class, 'enviarTeste'])
                ->middleware('permission:comunicacao.cadastrar')->name('teste');
            Route::post('{campanha}/disparar', [CampanhaController::class, 'disparar'])
                ->middleware('permission:comunicacao.enviar')->name('disparar');
            Route::post('{campanha}/interromper', [CampanhaController::class, 'interromper'])
                ->middleware('permission:comunicacao.enviar')->name('interromper');
            Route::delete('{campanha}', [CampanhaController::class, 'destroy'])
                ->middleware('permission:comunicacao.deletar')->name('destroy');
        });

        Route::prefix('recados')->name('recados.')->group(function (): void {
            Route::get('/', [RecadoController::class, 'index'])
                ->middleware('permission:comunicacao.visualizar')->name('index');
            Route::post('/', [RecadoController::class, 'store'])
                ->middleware('permission:comunicacao.cadastrar')->name('store');
            Route::put('{recado}', [RecadoController::class, 'update'])
                ->middleware('permission:comunicacao.editar')->name('update');
            Route::delete('{recado}', [RecadoController::class, 'destroy'])
                ->middleware('permission:comunicacao.deletar')->name('destroy');
        });
    });

    // ---------------------------------------------------- Financeiro
    Route::prefix('financeiro')->name('financeiro.')->group(function (): void {
        Route::middleware('permission:financeiro.visualizar')->group(function (): void {
            Route::get('/', [PainelController::class, 'index'])->name('index');
            Route::get('balancete', [PainelController::class, 'balancete'])->name('balancete');
            Route::get('lancamentos', [LancamentoController::class, 'index'])->name('lancamentos.index');
            Route::get('contas', [CadastrosController::class, 'contas'])->name('contas.index');
            Route::get('plano', [CadastrosController::class, 'plano'])->name('plano.index');
            Route::get('fundos', [CadastrosController::class, 'fundos'])->name('fundos.index');
            Route::get('fechamento', [FechamentoController::class, 'index'])->name('fechamento.index');
            Route::get('contagens', [ContagemController::class, 'index'])->name('contagens.index');
            Route::get('contagens/{contagem}', [ContagemController::class, 'show'])->name('contagens.show');
        });

        Route::middleware('permission:financeiro.cadastrar')->group(function (): void {
            Route::post('lancamentos', [LancamentoController::class, 'store'])->name('lancamentos.store');
            Route::post('transferencias', [LancamentoController::class, 'transferir'])->name('transferencias.store');
            Route::post('contas', [CadastrosController::class, 'guardarConta'])->name('contas.store');
            Route::post('plano', [CadastrosController::class, 'guardarPlano'])->name('plano.store');
            Route::post('fundos', [CadastrosController::class, 'guardarFundo'])->name('fundos.store');
        });

        Route::middleware('permission:financeiro.editar')->group(function (): void {
            Route::post('lancamentos/{lancamento}/baixar', [LancamentoController::class, 'baixar'])->name('lancamentos.baixar');
            Route::post('lancamentos/{lancamento}/estornar', [LancamentoController::class, 'estornar'])->name('lancamentos.estornar');
            Route::put('contas/{conta}', [CadastrosController::class, 'atualizarConta'])->name('contas.update');
            Route::post('configuracao', [CadastrosController::class, 'configurar'])->name('configuracao');
            Route::put('plano/{plano}', [CadastrosController::class, 'atualizarPlano'])->name('plano.update');
            Route::put('fundos/{fundo}', [CadastrosController::class, 'atualizarFundo'])->name('fundos.update');
        });

        Route::middleware('permission:financeiro.deletar')->group(function (): void {
            Route::delete('lancamentos/{lancamento}', [LancamentoController::class, 'destroy'])->name('lancamentos.destroy');
            Route::delete('plano/{plano}', [CadastrosController::class, 'removerPlano'])->name('plano.destroy');
        });

        // Contas a pagar
        Route::middleware('permission:financeiro.visualizar')->group(function (): void {
            Route::get('fornecedores', [ContaPagarController::class, 'fornecedores'])->name('fornecedores.index');
            Route::get('contas-pagar', [ContaPagarController::class, 'index'])->name('contas-pagar.index');
            Route::get('contas-pagar/{conta}/anexos/{anexo}', [ContaPagarController::class, 'baixarAnexo'])->name('contas-pagar.anexos.baixar');
            Route::get('orcamento', [OrcamentoController::class, 'index'])->name('orcamento.index');
            Route::get('conciliacao', [ConciliacaoController::class, 'index'])->name('conciliacao.index');
            Route::get('exportacao', [ExportacaoController::class, 'index'])->name('exportacao.index');
            Route::get('exportacao/csv', [ExportacaoController::class, 'csv'])->name('exportacao.csv');
            Route::get('relatorios/{relatorio}', [RelatorioFinanceiroController::class, 'gerar'])
                ->whereIn('relatorio', RelatorioFinanceiroController::RELATORIOS)
                ->middleware('throttle:relatorios')->name('relatorios');
        });

        Route::middleware('permission:financeiro.cadastrar')->group(function (): void {
            Route::post('fornecedores', [ContaPagarController::class, 'guardarFornecedor'])->name('fornecedores.store');
            Route::post('contas-pagar', [ContaPagarController::class, 'store'])->name('contas-pagar.store');
            Route::post('contas-pagar/do-chamado/{chamado}', [ContaPagarController::class, 'doChamado'])->name('contas-pagar.do-chamado');
            Route::post('contas-pagar/{conta}/anexos', [ContaPagarController::class, 'anexar'])->name('contas-pagar.anexos.store');
            Route::post('conciliacao/importar', [ConciliacaoController::class, 'importar'])->name('conciliacao.importar');
        });

        Route::middleware('permission:financeiro.editar')->group(function (): void {
            Route::put('fornecedores/{fornecedor}', [ContaPagarController::class, 'atualizarFornecedor'])->name('fornecedores.update');
            Route::post('contas-pagar/{conta}/baixar', [ContaPagarController::class, 'baixar'])->name('contas-pagar.baixar');
            Route::post('contas-pagar/{conta}/cancelar', [ContaPagarController::class, 'cancelar'])->name('contas-pagar.cancelar');
            Route::put('orcamento', [OrcamentoController::class, 'guardar'])->name('orcamento.guardar');
            Route::post('orcamento/copiar', [OrcamentoController::class, 'copiar'])->name('orcamento.copiar');
            Route::post('conciliacao/{linha}/conciliar', [ConciliacaoController::class, 'conciliar'])->name('conciliacao.conciliar');
            Route::post('conciliacao/{linha}/desfazer', [ConciliacaoController::class, 'desfazer'])->name('conciliacao.desfazer');
            Route::post('conciliacao/{linha}/ignorar', [ConciliacaoController::class, 'ignorar'])->name('conciliacao.ignorar');
            Route::post('conciliacao/{linha}/lancar', [ConciliacaoController::class, 'lancar'])->name('conciliacao.lancar');
        });

        Route::middleware('permission:financeiro.aprovar')->group(function (): void {
            Route::post('contas-pagar/{conta}/aprovar', [ContaPagarController::class, 'aprovar'])->name('contas-pagar.aprovar');
            Route::post('orcamento/aprovar', [OrcamentoController::class, 'aprovar'])->name('orcamento.aprovar');
        });

        Route::middleware('permission:financeiro.fechar')->group(function (): void {
            Route::post('fechamento', [FechamentoController::class, 'fechar'])->name('fechamento.fechar');
            Route::post('fechamento/{fechamento}/reabrir', [FechamentoController::class, 'reabrir'])->name('fechamento.reabrir');
        });

        // A contagem traz envelope com nome: escrever nela e escrever contribuicao.
        Route::middleware('permission:contribuicoes.cadastrar')->group(function (): void {
            Route::post('contagens', [ContagemController::class, 'store'])->name('contagens.store');
            Route::put('contagens/{contagem}/itens', [ContagemController::class, 'guardarItens'])->name('contagens.itens');
            Route::post('contagens/{contagem}/conferir', [ContagemController::class, 'conferir'])->name('contagens.conferir');
            Route::post('contagens/{contagem}/lancar', [ContagemController::class, 'lancar'])->name('contagens.lancar');
            Route::post('contribuicoes', [ContribuicaoController::class, 'store'])->name('contribuicoes.store');
        });

        Route::middleware('permission:contribuicoes.visualizar')->group(function (): void {
            Route::get('contribuicoes-online', [ContribuicaoOnlineController::class, 'index'])->name('contribuicoes-online.index');
            Route::get('contribuicoes-online/qr', [ContribuicaoOnlineController::class, 'qr'])->name('contribuicoes-online.qr');
            Route::get('contribuicoes-online/cartaz', [ContribuicaoOnlineController::class, 'cartaz'])->name('contribuicoes-online.cartaz');
            Route::get('contribuicoes', [ContribuicaoController::class, 'index'])->name('contribuicoes.index');
            Route::get('contribuicoes/exportar', [ContribuicaoController::class, 'exportar'])->name('contribuicoes.exportar');
            Route::get('contribuicoes/informe/{membro}', [ContribuicaoController::class, 'informe'])->name('contribuicoes.informe');
            Route::get('contribuicoes/{contribuicao}/recibo', [ContribuicaoController::class, 'recibo'])->name('contribuicoes.recibo');
        });

        Route::middleware('permission:contribuicoes.editar')->group(function (): void {
            Route::post('contribuicoes-online/configuracao', [ContribuicaoOnlineController::class, 'configurar'])->name('contribuicoes-online.configurar');
            Route::post('contribuicoes-online/{pagamento}/resolver', [ContribuicaoOnlineController::class, 'resolver'])->name('contribuicoes-online.resolver');
        });

        Route::post('contribuicoes/{contribuicao}/estornar', [ContribuicaoController::class, 'estornar'])
            ->middleware('permission:contribuicoes.editar')->name('contribuicoes.estornar');
    });

    // ---------------------------------------------------- Patrimonio
    Route::prefix('patrimonio')->name('patrimonio.')->group(function (): void {
        Route::middleware('permission:patrimonio.visualizar')->group(function (): void {
            Route::get('/', [BemController::class, 'index'])->name('index');
            Route::get('plaqueta/{plaqueta}', [BemController::class, 'porPlaqueta'])->name('plaqueta');
            Route::get('relatorios/{relatorio}', [RelatorioPatrimonioController::class, 'gerar'])->middleware('throttle:relatorios')->name('relatorios');
        });

        Route::middleware('permission:patrimonio.editar')->group(function (): void {
            Route::get('tombamento', [TombamentoController::class, 'index'])->name('tombamento');
            Route::post('tombamento/{lancamento}', [TombamentoController::class, 'tombar'])->name('tombamento.store');
            Route::get('etiquetas', [BemController::class, 'etiquetas'])->name('etiquetas');
            Route::get('categorias', [CategoriaPatrimonioController::class, 'index'])->name('categorias.index');
            Route::post('categorias', [CategoriaPatrimonioController::class, 'store'])->name('categorias.store');
            Route::put('categorias/{categoria}', [CategoriaPatrimonioController::class, 'update'])->name('categorias.update');
            Route::delete('categorias/{categoria}', [CategoriaPatrimonioController::class, 'destroy'])->name('categorias.destroy');
            Route::post('configuracao', [CategoriaPatrimonioController::class, 'configurar'])->name('configuracao');
            Route::get('inventarios', [InventarioController::class, 'index'])->name('inventarios.index');
            Route::post('inventarios', [InventarioController::class, 'store'])->name('inventarios.store');
            Route::get('inventarios/{inventario}', [InventarioController::class, 'show'])->name('inventarios.show');
            Route::get('inventarios/{inventario}/conferencia', [InventarioController::class, 'conferencia'])->name('inventarios.conferencia');
            Route::post('inventarios/{inventario}/conferir', [InventarioController::class, 'conferir'])->name('inventarios.conferir');
            Route::post('inventarios/{inventario}/concluir', [InventarioController::class, 'concluir'])->name('inventarios.concluir');
            Route::post('inventarios/{inventario}/setores', [InventarioController::class, 'corrigirSetores'])->name('inventarios.setores');
        });

        Route::post('/', [BemController::class, 'store'])->middleware('permission:patrimonio.cadastrar')->name('store');

        Route::get('{bem}', [BemController::class, 'show'])->middleware('permission:patrimonio.visualizar')->name('show');
        Route::get('{bem}/documentos/{documento}', [BemController::class, 'baixarDocumento'])->middleware('permission:patrimonio.visualizar')->name('documentos.baixar');
        Route::delete('{bem}', [BemController::class, 'destroy'])->middleware('permission:patrimonio.deletar')->name('destroy');
        Route::post('{bem}/baixar', [BemController::class, 'baixar'])->middleware('permission:patrimonio.deletar')->name('baixar');
        Route::post('{bem}/venda', [BemController::class, 'lancarVenda'])->middleware('permission:financeiro.cadastrar')->name('venda');

        Route::middleware('permission:patrimonio.editar')->group(function (): void {
            Route::put('{bem}', [BemController::class, 'update'])->name('update');
            Route::post('{bem}/transferir', [BemController::class, 'transferir'])->name('transferir');
            Route::post('{bem}/emprestar', [BemController::class, 'emprestar'])->name('emprestar');
            Route::post('{bem}/devolver', [BemController::class, 'devolver'])->name('devolver');
            Route::post('{bem}/manutencao', [BemController::class, 'manutencao'])->name('manutencao');
            Route::post('{bem}/anexos', [BemController::class, 'anexar'])->name('anexos');
        });
    });

    // ---------------------------------------------------- Gabinete pastoral
    Route::prefix('gabinete')->name('gabinete.')->group(function (): void {
        // A permissao abre o modulo. Quem le cada registro e a Policy.
        Route::middleware('permission:gabinete.visualizar')->group(function (): void {
            Route::get('/', [GabineteController::class, 'agenda'])->name('agenda');
            Route::post('agendamentos/{agendamento}/status', [GabineteController::class, 'mudarAgendamento'])->name('agendamentos.status');
            Route::get('disponibilidade', [GabineteController::class, 'disponibilidade'])->name('disponibilidade');
            Route::post('disponibilidade', [GabineteController::class, 'guardarFaixa'])->name('faixas.store');
            Route::delete('disponibilidade/{faixa}', [GabineteController::class, 'removerFaixa'])->name('faixas.destroy');
            Route::post('bloqueios', [GabineteController::class, 'guardarBloqueio'])->name('bloqueios.store');
            Route::delete('bloqueios/{bloqueio}', [GabineteController::class, 'removerBloqueio'])->name('bloqueios.destroy');
            Route::get('atendimentos', [GabineteController::class, 'atendimentos'])->name('atendimentos.index');
            Route::post('atendimentos', [GabineteController::class, 'guardarAtendimento'])->name('atendimentos.store');
            Route::get('atendimentos/{atendimento}', [GabineteController::class, 'verAtendimento'])->name('atendimentos.show');
            Route::put('atendimentos/{atendimento}', [GabineteController::class, 'atualizarAtendimento'])->name('atendimentos.update');
            Route::get('atendimentos/{atendimento}/imprimir', [GabineteController::class, 'imprimir'])->name('atendimentos.imprimir');
            Route::post('atendimentos/{atendimento}/tarefa', [GabineteController::class, 'criarTarefa'])->name('atendimentos.tarefa');
            Route::get('pessoas/{tipo}/{id}', [GabineteController::class, 'pessoa'])->whereNumber('id')->name('pessoa');
            Route::get('acompanhamentos', [GabineteController::class, 'acompanhamentos'])->name('acompanhamentos.index');
            Route::post('acompanhamentos', [GabineteController::class, 'guardarAcompanhamento'])->name('acompanhamentos.store');
            Route::put('acompanhamentos/{acompanhamento}', [GabineteController::class, 'atualizarAcompanhamento'])->name('acompanhamentos.update');
        });

        Route::middleware('permission:gabinete-agenda.visualizar')->group(function (): void {
            Route::get('secretaria', [SecretariaGabineteController::class, 'index'])->name('secretaria');
            Route::get('secretaria/vagas', [SecretariaGabineteController::class, 'vagas'])->name('secretaria.vagas');
        });

        Route::middleware('permission:gabinete-agenda.cadastrar')->group(function (): void {
            Route::post('secretaria', [SecretariaGabineteController::class, 'store'])->name('secretaria.store');
        });

        Route::middleware('permission:gabinete-agenda.editar')->group(function (): void {
            Route::post('secretaria/{agendamento}/remarcar', [SecretariaGabineteController::class, 'remarcar'])->name('secretaria.remarcar');
            Route::post('secretaria/{agendamento}/cancelar', [SecretariaGabineteController::class, 'cancelar'])->name('secretaria.cancelar');
        });

        Route::get('transferencia', [TransferenciaGabineteController::class, 'index'])->name('transferencia');
        Route::post('transferencia', [TransferenciaGabineteController::class, 'transferir'])->name('transferencia.store');
    });

    // ---------------------------------------------------- Pequenos grupos
    Route::prefix('pgs')->name('pg.')->group(function (): void {
        Route::middleware('permission:pequenos-grupos.visualizar')->group(function (): void {
            Route::get('/', [PgController::class, 'index'])->name('index');
            Route::get('organizacao', [PgController::class, 'organizacao'])->name('organizacao');
            Route::get('temas', [TemasController::class, 'index'])->name('temas.index');
            Route::get('arvore', [PgController::class, 'arvore'])->name('arvore');
            Route::get('mapa', [PgController::class, 'mapa'])->name('mapa');
            Route::get('declarados', [PgController::class, 'declarados'])->name('declarados');
            Route::get('relatorios', [RelatoriosController::class, 'index'])->name('relatorios.index');
            Route::get('relatorios/{reuniao}', [RelatoriosController::class, 'show'])->whereNumber('reuniao')->name('relatorios.show');
            Route::get('participantes', [PessoasController::class, 'participantes'])->name('participantes.index');
            Route::get('lideres', [PessoasController::class, 'lideres'])->name('lideres.index');
            Route::get('consolidado', [PgController::class, 'consolidadoPdf'])->middleware('throttle:relatorios')->name('consolidado');
            Route::get('excel', [PgController::class, 'excel'])->middleware('throttle:relatorios')->name('excel');
            Route::get('{grupo}', [PgController::class, 'show'])->whereNumber('grupo')->name('show');
            Route::get('{grupo}/reunioes/{reuniao}/pdf', [PgController::class, 'relatorioPdf'])->whereNumber('grupo')->middleware('throttle:relatorios')->name('reunioes.pdf');
        });

        Route::middleware('permission:pequenos-grupos.cadastrar')->group(function (): void {
            Route::post('/', [PgController::class, 'store'])->name('store');
            Route::post('redes', [PgController::class, 'guardarRede'])->name('redes.store');
            Route::post('redes/{rede}/regioes', [PgController::class, 'guardarRegiao'])->name('regioes.store');
            Route::post('temas', [TemasController::class, 'store'])->name('temas.store');
            Route::post('{grupo}/lideres', [PgController::class, 'guardarLider'])->whereNumber('grupo')->name('lideres.store');
            Route::post('{grupo}/participantes', [PgController::class, 'guardarParticipante'])->whereNumber('grupo')->name('participantes.store');
            Route::get('{grupo}/reunioes/lancar', [PgController::class, 'formularioDeRelatorio'])->whereNumber('grupo')->name('reunioes.lancar');
            Route::post('{grupo}/reunioes', [PgController::class, 'lancar'])->whereNumber('grupo')->name('reunioes.store');
        });

        Route::middleware('permission:pequenos-grupos.editar')->group(function (): void {
            Route::put('{grupo}', [PgController::class, 'update'])->whereNumber('grupo')->name('update');
            Route::put('temas/{tema}', [TemasController::class, 'update'])->whereNumber('tema')->name('temas.update');
            Route::put('regioes/{regiao}', [RegioesController::class, 'update'])->whereNumber('regiao')->name('regioes.update');
            Route::put('participantes/{participante}/observacao', [PessoasController::class, 'guardarObservacao'])->whereNumber('participante')->name('participantes.observacao');
            Route::post('{grupo}/lideres/{lider}/encerrar', [PgController::class, 'encerrarLider'])->whereNumber('grupo')->name('lideres.encerrar');
            Route::post('{grupo}/participantes/{participante}/saida', [PgController::class, 'registrarSaida'])->whereNumber('grupo')->name('participantes.saida');
            Route::post('{grupo}/multiplicar', [PgController::class, 'multiplicar'])->whereNumber('grupo')->name('multiplicar');
            Route::post('{grupo}/encerrar', [PgController::class, 'encerrar'])->whereNumber('grupo')->name('encerrar');
        });

        Route::middleware('permission:pequenos-grupos.deletar')->group(function (): void {
            Route::delete('temas/{tema}', [TemasController::class, 'destroy'])->whereNumber('tema')->name('temas.destroy');
            Route::delete('regioes/{regiao}', [RegioesController::class, 'destroy'])->whereNumber('regiao')->name('regioes.destroy');
        });
    });

    // ---------------------------------------------------- Escola Dominical
    Route::prefix('ebd')->name('ebd.')->group(function (): void {
        Route::middleware('permission:ebd.visualizar')->group(function (): void {
            Route::get('/', [EbdController::class, 'index'])->name('index');
            Route::get('periodos', [EbdController::class, 'periodos'])->name('periodos.index');
            Route::get('classes/{classe}', [EbdController::class, 'classe'])->name('classes.show');
            Route::get('classes/{classe}/chamada', [EbdController::class, 'chamada'])->name('classes.chamada');
            Route::get('classes/{classe}/caderneta', [EbdController::class, 'caderneta'])->name('classes.caderneta');
            Route::get('classes/{classe}/excel', [EbdController::class, 'alunosExcel'])->name('classes.excel');
            Route::get('quadro', [EbdController::class, 'quadroPdf'])->name('quadro');
            Route::get('periodos/{periodo}/relatorio', [EbdController::class, 'relatorioPeriodo'])->name('periodos.relatorio');
            Route::get('periodos/{periodo}/promocao', [EbdController::class, 'promocao'])->name('periodos.promocao');
        });

        Route::middleware('permission:ebd.cadastrar')->group(function (): void {
            Route::post('classes', [EbdController::class, 'guardarClasse'])->name('classes.store');
            Route::post('periodos', [EbdController::class, 'guardarPeriodo'])->name('periodos.store');
            Route::post('classes/{classe}/matriculas', [EbdController::class, 'matricular'])->name('matriculas.store');
            Route::post('classes/{classe}/professores', [EbdController::class, 'guardarProfessor'])->name('professores.store');
            Route::post('classes/{classe}/aulas', [EbdController::class, 'guardarAula'])->name('aulas.store');
        });

        Route::middleware('permission:ebd.editar')->group(function (): void {
            Route::put('classes/{classe}', [EbdController::class, 'atualizarClasse'])->name('classes.update');
            Route::post('periodos/{periodo}/status', [EbdController::class, 'mudarPeriodo'])->name('periodos.status');
            Route::post('periodos/{periodo}/promover', [EbdController::class, 'promover'])->name('periodos.promover');
            Route::post('classes/{classe}/matriculas/{matricula}/transferir', [EbdController::class, 'transferir'])->name('matriculas.transferir');
            Route::post('classes/{classe}/matriculas/{matricula}/desistir', [EbdController::class, 'desistir'])->name('matriculas.desistir');
            Route::delete('classes/{classe}/professores/{professor}', [EbdController::class, 'removerProfessor'])->name('professores.destroy');
            Route::post('classes/{classe}/aulas/{aula}/chamada', [EbdController::class, 'registrarChamada'])->name('aulas.chamada');
            Route::post('oferta', [EbdController::class, 'enviarOferta'])->name('oferta');
        });
    });

    // ---------------------------------------------------- Departamento infantil
    Route::prefix('infantil')->name('infantil.')->group(function (): void {
        Route::middleware('permission:infantil.visualizar')->group(function (): void {
            Route::get('/', [SessaoController::class, 'index'])->name('index');
            Route::get('sessoes/{sessao}/checkin', [SessaoController::class, 'checkin'])->name('checkin');
        });

        Route::middleware('permission:infantil.cadastrar')->group(function (): void {
            Route::post('sessoes', [SessaoController::class, 'abrir'])->name('sessoes.abrir');
            Route::post('sessoes/{sessao}/encerrar', [SessaoController::class, 'encerrar'])->name('sessoes.encerrar');
            Route::post('sessoes/{sessao}/ler', [SessaoController::class, 'lerResponsavel'])->name('sessoes.ler');
            Route::post('sessoes/{sessao}/checkins', [SessaoController::class, 'registrar'])->name('checkins.store');
            Route::post('sessoes/{sessao}/checkins/{checkin}/retirar', [SessaoController::class, 'retirar'])
                ->middleware('throttle:infantil-retirada')->name('checkins.retirar');
            Route::post('sessoes/{sessao}/checkins/{checkin}/excepcional', [SessaoController::class, 'excepcional'])
                ->middleware('throttle:infantil-retirada')->name('checkins.excepcional');
            Route::post('sessoes/{sessao}/checkins/{checkin}/chamar', [SessaoController::class, 'chamar'])->name('checkins.chamar');
            Route::post('criancas', [CriancaController::class, 'store'])->name('criancas.store');
        });

        Route::middleware('permission:infantil.editar')->group(function (): void {
            Route::get('criancas', [CriancaController::class, 'index'])->name('criancas.index');
            Route::post('criancas/trazer-filhos', [CriancaController::class, 'trazerFilhos'])->name('criancas.trazer');
            Route::get('criancas/{crianca}', [CriancaController::class, 'show'])->name('criancas.show');
            Route::post('criancas/{crianca}', [CriancaController::class, 'update'])->name('criancas.update');
            Route::post('criancas/{crianca}/consentimento', [CriancaController::class, 'consentir'])->name('criancas.consentir');
            Route::post('criancas/{crianca}/responsaveis', [CriancaController::class, 'guardarResponsavel'])->name('responsaveis.store');
            Route::put('criancas/{crianca}/responsaveis/{responsavel}', [CriancaController::class, 'atualizarResponsavel'])->name('responsaveis.update');
            Route::delete('criancas/{crianca}/responsaveis/{responsavel}', [CriancaController::class, 'removerResponsavel'])->name('responsaveis.destroy');
            Route::get('salas', [SalaController::class, 'index'])->name('salas.index');
            Route::post('salas', [SalaController::class, 'store'])->name('salas.store');
            Route::get('salas/{sala}', [SalaController::class, 'show'])->name('salas.show');
            Route::put('salas/{sala}', [SalaController::class, 'update'])->name('salas.update');
        });

        Route::get('relatorios/{relatorio}', [RelatorioInfantilController::class, 'gerar'])
            ->whereIn('relatorio', RelatorioInfantilController::RELATORIOS)
            ->middleware(['permission:infantil.exportar', 'throttle:relatorios'])
            ->name('relatorios');
    });

    // ---------------------------------------------------- Agenda e tarefas
    Route::prefix('agenda')->name('agenda.')->group(function (): void {
        Route::post('series', [AgendaController::class, 'guardarSerie'])
            ->middleware('permission:agenda.cadastrar')->name('series.store');
        Route::delete('series/{serie}', [AgendaController::class, 'encerrarSerie'])
            ->middleware('permission:agenda.editar')->name('series.encerrar');
        Route::post('{programacao}/responsaveis', [AgendaController::class, 'guardarResponsavel'])
            ->middleware('permission:agenda.editar')->name('responsaveis.store');
        Route::delete('{programacao}/responsaveis/{responsavel}', [AgendaController::class, 'removerResponsavel'])
            ->middleware('permission:agenda.editar')->name('responsaveis.destroy');
    });

    // A tela vale para todo mundo: quem nao tem o modulo ve so as proprias tarefas.
    Route::prefix('tarefas')->name('tarefas.')->group(function (): void {
        Route::get('/', [TarefaController::class, 'index'])->name('index');
        Route::post('/', [TarefaController::class, 'store'])
            ->middleware('permission:tarefas.cadastrar')->name('store');
        Route::get('{tarefa}', [TarefaController::class, 'show'])->name('show');
        Route::put('{tarefa}', [TarefaController::class, 'update'])->name('update');
        Route::post('{tarefa}/status', [TarefaController::class, 'mudarStatus'])->name('status');
        Route::post('{tarefa}/itens', [TarefaController::class, 'guardarItem'])->name('itens.store');
        Route::post('{tarefa}/itens/{item}', [TarefaController::class, 'alternarItem'])->name('itens.alternar');
        Route::delete('{tarefa}/itens/{item}', [TarefaController::class, 'removerItem'])->name('itens.destroy');
        Route::post('{tarefa}/comentarios', [TarefaController::class, 'comentar'])->name('comentarios.store');
        Route::post('{tarefa}/anexos', [TarefaController::class, 'anexar'])->name('anexos.store');
        Route::get('{tarefa}/anexos/{anexo}', [TarefaController::class, 'baixarAnexo'])->name('anexos.baixar');
        Route::delete('{tarefa}/anexos/{anexo}', [TarefaController::class, 'removerAnexo'])->name('anexos.destroy');
        Route::delete('{tarefa}', [TarefaController::class, 'destroy'])->name('destroy');
    });

    // ---------------------------------------------------- WhatsApp
    Route::prefix('whatsapp/conexoes')->name('whatsapp.conexoes.')->group(function (): void {
        Route::get('/', [WhatsAppConexaoController::class, 'index'])
            ->middleware('permission:whatsapp.visualizar')->name('index');
        Route::post('/', [WhatsAppConexaoController::class, 'store'])
            ->middleware('permission:whatsapp.cadastrar')->name('store');

        Route::middleware('permission:whatsapp.visualizar')->group(function (): void {
            Route::get('{conexao}/estado', [WhatsAppConexaoController::class, 'estado'])->name('estado');
            Route::get('{conexao}/webhook', [WhatsAppConexaoController::class, 'conferirWebhook'])->name('webhook.conferir');
        });

        Route::middleware('permission:whatsapp.editar')->group(function (): void {
            Route::put('{conexao}', [WhatsAppConexaoController::class, 'update'])->name('update');
            Route::post('{conexao}/verificar', [WhatsAppConexaoController::class, 'verificar'])->name('verificar');
            Route::post('{conexao}/qr-code', [WhatsAppConexaoController::class, 'qrCode'])->name('qr-code');
            Route::post('{conexao}/desconectar', [WhatsAppConexaoController::class, 'desconectar'])->name('desconectar');
            Route::post('{conexao}/webhook', [WhatsAppConexaoController::class, 'configurarWebhook'])->name('webhook.configurar');
            Route::post('{conexao}/teste', [WhatsAppConexaoController::class, 'enviarTeste'])->name('teste');
        });

        Route::delete('{conexao}', [WhatsAppConexaoController::class, 'destroy'])
            ->middleware('permission:whatsapp.deletar')->name('destroy');
    });

    // ---------------------------------------------------- Visitantes e congregados
    Route::get('pessoas/buscar', [PessoaController::class, 'buscar'])
        ->middleware('permission:membros.visualizar|visitantes.visualizar')
        ->name('pessoas.buscar');

    Route::prefix('visitantes')->name('visitantes.')->group(function (): void {
        Route::get('/', [VisitanteController::class, 'index'])
            ->middleware('permission:visitantes.visualizar')
            ->name('index');

        Route::get('cartaz', [VisitanteController::class, 'cartaz'])
            ->middleware(['permission:visitantes.visualizar', 'throttle:relatorios'])
            ->name('cartaz');

        Route::post('/', [VisitanteController::class, 'store'])
            ->middleware('permission:visitantes.cadastrar')
            ->name('store');

        Route::get('{visitante}', [VisitanteController::class, 'show'])
            ->middleware('permission:visitantes.visualizar')
            ->name('show');

        Route::post('{visitante}/visitas', [VisitanteController::class, 'registrarVisita'])
            ->middleware('permission:visitantes.cadastrar')
            ->name('visitas.store');

        Route::post('{visitante}/acompanhamentos', [VisitanteController::class, 'registrarContato'])
            ->middleware('permission:visitantes.cadastrar')
            ->name('acompanhamentos.store');

        Route::put('{visitante}', [VisitanteController::class, 'update'])
            ->middleware('permission:visitantes.editar')
            ->name('update');

        Route::post('{visitante}/congregado', [VisitanteController::class, 'tornarCongregado'])
            ->middleware('permission:visitantes.editar')
            ->name('congregado');

        Route::post('{visitante}/sem-retorno', [VisitanteController::class, 'marcarSemRetorno'])
            ->middleware('permission:visitantes.editar')
            ->name('sem-retorno');

        Route::delete('{visitante}', [VisitanteController::class, 'destroy'])
            ->middleware('permission:visitantes.deletar')
            ->name('destroy');
    });

    Route::prefix('portal')->name('portal.')->middleware('membro.vinculado')->group(function (): void {
        // Sem ID na URL: vale sempre a ficha de quem esta logado.
        Route::get('gabinete/vagas', [PortalGabineteController::class, 'vagas'])->name('gabinete.vagas');
        Route::post('gabinete', [PortalGabineteController::class, 'solicitar'])->middleware('throttle:evento-inscricao')->name('gabinete.solicitar');
        Route::post('gabinete/{agendamento}', [PortalGabineteController::class, 'responder'])->name('gabinete.responder');
        Route::get('pg/regioes/{regiao}', [PortalPgController::class, 'supervisao'])->name('pg.supervisao');
        Route::get('pg/{grupo}', [PortalPgController::class, 'grupo'])->name('pg.grupo');
        Route::post('pg/{grupo}/reunioes', [PortalPgController::class, 'lancar'])->name('pg.lancar');
        Route::post('pg/{grupo}/visitantes', [PortalPgController::class, 'guardarVisitante'])->name('pg.visitantes');
        Route::post('pg/{grupo}/participantes/{participante}/saida', [PortalPgController::class, 'registrarSaida'])->name('pg.saida');
        Route::get('pg/{grupo}/reunioes/{reuniao}/pdf', [PortalPgController::class, 'relatorioPdf'])->middleware('throttle:relatorios')->name('pg.pdf');
        Route::get('ebd/{classe}', [PortalEbdController::class, 'classe'])->name('ebd.classe');
        Route::post('ebd/{classe}/chamada', [PortalEbdController::class, 'chamada'])->name('ebd.chamada');
        Route::post('ebd/{classe}/matriculas', [PortalEbdController::class, 'matricular'])->name('ebd.matricular');
        Route::post('filhos', [PortalFilhosController::class, 'store'])->name('filhos.store');
        Route::post('filhos/trazer', [PortalFilhosController::class, 'trazer'])->name('filhos.trazer');
        Route::put('filhos/{crianca}', [PortalFilhosController::class, 'update'])->name('filhos.update');
        Route::post('filhos/{crianca}/responsaveis', [PortalFilhosController::class, 'guardarResponsavel'])->name('filhos.responsaveis.store');
        Route::put('filhos/{crianca}/responsaveis/{responsavel}', [PortalFilhosController::class, 'autorizar'])->name('filhos.responsaveis.update');
        Route::post('contribuir', [PortalContribuicaoController::class, 'iniciar'])
            ->middleware('throttle:contribuicao-inicio')->name('contribuir');
        Route::post('contribuicoes/lembrete', [PortalContribuicaoController::class, 'lembrete'])->name('contribuicoes.lembrete');
        Route::get('contribuicoes/informe/{ano}', [PortalContribuicaoController::class, 'informe'])
            ->whereNumber('ano')->name('contribuicoes.informe');
        Route::get('contribuicoes/{contribuicao}/recibo', [PortalContribuicaoController::class, 'recibo'])->name('contribuicoes.recibo');
        Route::get('/', [PortalMembroController::class, 'index'])->name('index');

        Route::put('comunicacoes', [PortalMembroController::class, 'comunicacoes'])->name('comunicacoes');

        Route::put('reconhecimento-facial', [PortalMembroController::class, 'reconhecimentoFacial'])
            ->name('reconhecimento-facial');

        Route::get('fotos/{foto}/{tamanho}', [PortalMembroController::class, 'arquivo'])
            ->whereIn('tamanho', FotosDoAlbum::TAMANHOS)
            ->withoutMiddleware('throttle:escrita')
            ->middleware('throttle:galeria')
            ->name('fotos.arquivo');

        Route::post('fotos/{foto}/nao-sou-eu', [PortalMembroController::class, 'naoSouEu'])
            ->name('fotos.nao-sou-eu');
    });

    // ----------------------------------------------------------------- Eventos
    Route::prefix('eventos')->name('eventos.')->group(function (): void {
        Route::get('/', [EventoController::class, 'index'])
            ->middleware('permission:eventos.visualizar')
            ->name('index');

        Route::post('/', [EventoController::class, 'store'])
            ->middleware('permission:eventos.cadastrar')
            ->name('store');

        Route::get('{evento}', [EventoController::class, 'show'])
            ->middleware('permission:eventos.visualizar')
            ->name('show');

        Route::put('{evento}', [EventoController::class, 'update'])
            ->middleware('permission:eventos.editar')
            ->name('update');

        Route::delete('{evento}', [EventoController::class, 'destroy'])
            ->middleware('permission:eventos.deletar')
            ->name('destroy');

        Route::post('{evento}/album', [EventoController::class, 'abrirAlbum'])
            ->middleware('permission:galeria.cadastrar')
            ->name('album');

        // ---------------------------------------------------------- Abas
        Route::middleware('permission:eventos.editar')->group(function (): void {
            Route::put('{evento}/inscricao-publica', [EventoController::class, 'atualizarInscricaoPublica'])
                ->name('inscricao-publica.atualizar');
            Route::post('{evento}/inscricoes', [EventoController::class, 'guardarInscricao'])
                ->name('inscricoes.store');
            Route::post('{evento}/inscricoes/{inscricao}/cancelar', [EventoController::class, 'cancelarInscricao'])
                ->name('inscricoes.cancelar');
            Route::post('{evento}/inscricoes/{inscricao}/visitante', [VisitanteController::class, 'aPartirDeInscricao'])
                ->middleware('permission:visitantes.cadastrar')
                ->name('inscricoes.visitante');
            Route::post('{evento}/inscricoes/{inscricao}/reenviar-credencial', [EventoController::class, 'reenviarCredencial'])
                ->name('inscricoes.reenviar-credencial');

            Route::post('{evento}/presencas/gerar', [EventoController::class, 'gerarListaDePresenca'])
                ->name('presencas.gerar');
            Route::post('{evento}/presencas', [EventoController::class, 'registrarPresencas'])
                ->name('presencas.registrar');
            Route::post('{evento}/presencas/avulsa', [EventoController::class, 'adicionarPresencaAvulsa'])
                ->name('presencas.avulsa');

            Route::post('{evento}/movimentos', [EventoController::class, 'guardarMovimento'])
                ->name('movimentos.store');
            Route::delete('{evento}/movimentos/{movimento}', [EventoController::class, 'removerMovimento'])
                ->name('movimentos.destroy');

            Route::post('{evento}/cardapios', [EventoController::class, 'guardarCardapio'])
                ->name('cardapios.store');
            Route::delete('{evento}/cardapios/{cardapio}', [EventoController::class, 'removerCardapio'])
                ->name('cardapios.destroy');

            Route::post('{evento}/compras', [EventoController::class, 'guardarCompra'])
                ->name('compras.store');
            Route::put('{evento}/compras/{compra}', [EventoController::class, 'atualizarCompra'])
                ->name('compras.update');
            Route::delete('{evento}/compras/{compra}', [EventoController::class, 'removerCompra'])
                ->name('compras.destroy');

            Route::post('{evento}/cantina', [EventoController::class, 'guardarCantina'])
                ->name('cantina.store');
            Route::put('{evento}/cantina/{item}', [EventoController::class, 'atualizarCantina'])
                ->name('cantina.update');
            Route::delete('{evento}/cantina/{item}', [EventoController::class, 'removerCantina'])
                ->name('cantina.destroy');

            Route::post('{evento}/equipes', [EventoController::class, 'guardarEquipe'])
                ->name('equipes.store');
            Route::put('{evento}/equipes/{equipe}', [EventoController::class, 'atualizarEquipe'])
                ->name('equipes.update');
            Route::delete('{evento}/equipes/{equipe}', [EventoController::class, 'removerEquipe'])
                ->name('equipes.destroy');
        });

        // ----------------------------------------------------- Relatorios
        Route::middleware('permission:eventos.visualizar')->group(function (): void {
            Route::get('{evento}/inscricoes/{inscricao}/ficha', [EventoController::class, 'fichaDeInscricao'])
                ->name('inscricoes.ficha');
            Route::get('{evento}/presencas/pdf', [EventoController::class, 'listaDePresencaPdf'])
                ->name('presencas.pdf');
            Route::get('{evento}/financeiro/pdf', [EventoController::class, 'relatorioFinanceiroPdf'])
                ->name('financeiro.pdf');
            Route::get('{evento}/inscritos/exportar', [EventoController::class, 'exportarInscritos'])
                ->name('inscritos.exportar');
        });
    });
});

{{--
    Estilo compartilhado das fichas impressas (membro, batismo, carta de
    transferência). O dompdf entende um subconjunto bem pequeno de CSS — nada de
    flex, grid ou variáveis: tabela e float é o que funciona de verdade.
--}}
<style>
    @page { margin: 20mm 15mm; }

    body {
        font-family: 'DejaVu Sans', sans-serif;
        font-size: 9.5pt;
        color: #1e293b;
        line-height: 1.45;
    }

    .cabecalho { border-bottom: 2px solid #2563eb; padding-bottom: 8px; margin-bottom: 14px; }
    .cabecalho .igreja { font-size: 15pt; font-weight: bold; color: #2563eb; }
    .cabecalho .subtitulo { font-size: 8pt; color: #64748b; text-transform: uppercase; letter-spacing: 1.2px; }
    .cabecalho .documento { font-size: 11pt; font-weight: bold; margin-top: 6px; }

    .secao { margin-top: 12px; }
    .secao-titulo {
        background: #eff6ff;
        color: #2563eb;
        font-size: 8pt;
        font-weight: bold;
        text-transform: uppercase;
        letter-spacing: 1px;
        padding: 4px 7px;
        border-left: 3px solid #2563eb;
    }

    table.campos { width: 100%; border-collapse: collapse; margin-top: 5px; }
    table.campos td { padding: 3px 7px 3px 0; vertical-align: top; }
    table.campos .rotulo { font-size: 7.5pt; color: #64748b; text-transform: uppercase; letter-spacing: 0.6px; }
    table.campos .valor { border-bottom: 1px solid #cbd5e1; padding-bottom: 2px; min-height: 12px; }

    table.lista { width: 100%; border-collapse: collapse; margin-top: 5px; }
    table.lista th {
        background: #f1f5f9;
        font-size: 7.5pt;
        text-transform: uppercase;
        letter-spacing: 0.6px;
        text-align: left;
        padding: 4px 7px;
        border: 1px solid #e2e8f0;
    }
    table.lista td { padding: 4px 7px; border: 1px solid #e2e8f0; }

    .texto-longo { border: 1px solid #cbd5e1; padding: 6px; margin-top: 5px; min-height: 28px; }

    .foto-3x4 {
        width: 90px;
        height: 120px;
        border: 1px solid #cbd5e1;
        object-fit: cover;
    }

    .aviso-lgpd {
        margin-top: 18px;
        padding: 7px 9px;
        border: 1px solid #f59e0b;
        background: #fffbeb;
        font-size: 8pt;
        color: #b45309;
        text-align: center;
    }

    .rodape { margin-top: 10px; font-size: 7.5pt; color: #94a3b8; text-align: center; }
</style>

@php
    $salaNome = $reserva->sala->nome_numero ?? $reserva->sala->nome;
    $dataFormatada = \Carbon\Carbon::parse($reserva->data)->format('d/m/Y');
    $horariosLista = $reserva->horarios ?? collect();
    $refId = isset($reserva->id) ? '#' . str_pad((string) $reserva->id, 4, '0', STR_PAD_LEFT) : null;
    $pessoas = $reserva->quantidade_pessoas ?? null;
    $tipoUsoRaw = $reserva->tipo_de_uso ?? null;
    $tipoUso = is_object($tipoUsoRaw) ? ($tipoUsoRaw->value ?? null) : $tipoUsoRaw;
    $edificioNome = ($reserva->sala && $reserva->sala->relationLoaded('edificio') && $reserva->sala->edificio)
        ? $reserva->sala->edificio->nome
        : null;
    $piso = $reserva->sala->piso ?? null;
    $salaSubtitulo = collect([$edificioNome, ($piso !== null && $piso !== '') ? 'Piso ' . $piso : null])->filter()->implode(' · ');
@endphp
    <!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="dark">
    <meta name="supported-color-schemes" content="dark">
    <title>Reserva Aprovada — UFP Salas</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        .acrylic-canvas {
            background-color: #102022;
            background-image:
                radial-gradient(circle at 12% 14%, rgba(16, 185, 129, 0.38) 0%, rgba(16, 185, 129, 0) 44%),
                radial-gradient(circle at 88% 18%, rgba(56, 189, 248, 0.24) 0%, rgba(56, 189, 248, 0) 42%),
                radial-gradient(circle at 55% 92%, rgba(0, 118, 75, 0.32) 0%, rgba(0, 118, 75, 0) 48%),
                linear-gradient(145deg, #0d211d 0%, #13252f 52%, #141e29 100%);
        }
        .acrylic-card {
            background-color: #192b30;
            background-image: linear-gradient(145deg, rgba(255, 255, 255, 0.14) 0%, rgba(255, 255, 255, 0.05) 100%);
            backdrop-filter: blur(22px) saturate(160%);
            -webkit-backdrop-filter: blur(22px) saturate(160%);
            border: 1px solid rgba(255, 255, 255, 0.22);
            box-shadow: 0 28px 65px rgba(0, 0, 0, 0.34), inset 0 1px 0 rgba(255, 255, 255, 0.30);
        }
        .acrylic-tile {
            background-color: #21343a;
            background-image: linear-gradient(160deg, rgba(255, 255, 255, 0.10) 0%, rgba(255, 255, 255, 0.04) 100%);
            border: 1px solid rgba(255, 255, 255, 0.14);
        }
        @media only screen and (max-width: 600px) {
            .outer-pad { padding: 20px 12px !important; }
            .inner-pad { padding-left: 20px !important; padding-right: 20px !important; }
            .bento-cell { display: block !important; width: 100% !important; box-sizing: border-box !important; }
            .bento-spacer { display: block !important; width: 100% !important; height: 12px !important; }
            .hero-title { font-size: 24px !important; }
        }
    </style>
</head>
<body class="acrylic-canvas" style="margin:0; padding:0; background-color:#102022; background-image:radial-gradient(circle at 12% 14%, rgba(16, 185, 129, 0.38) 0%, rgba(16, 185, 129, 0) 44%), radial-gradient(circle at 88% 18%, rgba(56, 189, 248, 0.24) 0%, rgba(56, 189, 248, 0) 42%), linear-gradient(145deg, #0d211d 0%, #13252f 52%, #141e29 100%); color:#ffffff; font-family:'Plus Jakarta Sans','Segoe UI',Arial,sans-serif; -webkit-font-smoothing:antialiased;">

<!-- Texto de pré-visualização -->
<div style="display:none; max-height:0; overflow:hidden; opacity:0; font-size:1px; line-height:1px; color:transparent; mso-hide:all;">
    A tua reserva para {{ $salaNome }} ({{ $dataFormatada }}) foi aprovada.
</div>

<table role="presentation" class="acrylic-canvas" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%; min-height:100vh; border-collapse:collapse;">
    <tr>
        <td align="center" class="outer-pad" style="padding:44px 20px;">

            <!-- Painel principal em acrílico -->
            <table role="presentation" class="acrylic-card" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%; max-width:660px; background-color:#192b30; background-image:linear-gradient(145deg, rgba(255,255,255,0.14) 0%, rgba(255,255,255,0.05) 100%); border:1px solid rgba(255,255,255,0.22); border-radius:24px; border-collapse:separate; border-spacing:0;">

                <!-- Cabeçalho -->
                <tr>
                    <td class="inner-pad" style="padding:26px 34px 22px 34px; border-bottom:1px solid rgba(255,255,255,0.12); background-image:linear-gradient(120deg, rgba(16,185,129,0.22) 0%, rgba(255,255,255,0.03) 65%); border-radius:24px 24px 0 0;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">
                            <tr>
                                <td align="left" valign="middle">
                                    <div style="font-family:'Syne','Segoe UI',Arial,sans-serif; font-size:21px; font-weight:800; letter-spacing:0.02em; color:#ffffff; line-height:1.1;">
                                        UFP <span style="font-weight:400; color:rgba(255,255,255,0.62);">SALAS</span>
                                    </div>
                                    <div style="margin-top:4px; font-size:10px; font-weight:600; letter-spacing:0.14em; text-transform:uppercase; color:rgba(255,255,255,0.52);">
                                        Gestão de Espaços
                                    </div>
                                </td>
                                <td align="right" valign="middle">
                                        <span style="display:inline-block; padding:6px 14px; background-color:rgba(16,185,129,0.18); border:1px solid rgba(110,231,183,0.45); border-radius:999px; font-size:11px; font-weight:700; letter-spacing:0.09em; text-transform:uppercase; color:#6ee7b7; white-space:nowrap;">
                                            &#9679;&nbsp; Aprovada
                                        </span>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                <!-- Saudação -->
                <tr>
                    <td class="inner-pad" style="padding:32px 34px 24px 34px;">
                        <div style="margin-bottom:10px; font-size:11px; font-weight:700; letter-spacing:0.14em; text-transform:uppercase; color:#6ee7b7;">
                            Reserva Confirmada @if($refId)&middot; Ref. {{ $refId }}@endif
                        </div>

                        <h1 class="hero-title" style="margin:0 0 10px 0; font-family:'Syne','Segoe UI',Arial,sans-serif; font-size:28px; font-weight:700; line-height:1.2; color:#ffffff;">
                            Olá, {{ $reserva->utilizador->nome }}!
                        </h1>

                        <p style="margin:0; font-size:15px; line-height:1.65; color:rgba(255,255,255,0.80);">
                            A tua reserva no sistema <strong style="color:#ffffff;">UFP Salas</strong> foi <strong style="color:#6ee7b7;">aprovada</strong> e o espaço está garantido para ti.
                        </p>
                    </td>
                </tr>

                <!-- Grelha Bento -->
                <tr>
                    <td class="inner-pad" style="padding:0 34px;">

                        <!-- Linha 1: Sala + Data -->
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%; border-collapse:collapse;">
                            <tr>
                                <td class="bento-cell acrylic-tile" width="48%" valign="top" style="width:48%; padding:18px 20px; background-color:rgba(255,255,255,0.07); border:1px solid rgba(255,255,255,0.14); border-radius:16px;">
                                    <div style="font-size:10px; font-weight:700; letter-spacing:0.12em; text-transform:uppercase; color:rgba(255,255,255,0.55);">
                                        Sala
                                    </div>
                                    <div style="margin-top:8px; font-family:'Syne','Segoe UI',Arial,sans-serif; font-size:20px; font-weight:700; color:#ffffff; line-height:1.2;">
                                        {{ $salaNome }}
                                    </div>
                                    @if ($salaSubtitulo)
                                        <div style="margin-top:5px; font-size:12px; color:rgba(255,255,255,0.62);">
                                            {{ $salaSubtitulo }}
                                        </div>
                                    @endif
                                </td>

                                <td class="bento-spacer" width="12" style="width:12px; font-size:0; line-height:0;">&nbsp;</td>

                                <td class="bento-cell acrylic-tile" width="48%" valign="top" style="width:48%; padding:18px 20px; background-color:rgba(255,255,255,0.07); border:1px solid rgba(255,255,255,0.14); border-radius:16px;">
                                    <div style="font-size:10px; font-weight:700; letter-spacing:0.12em; text-transform:uppercase; color:rgba(255,255,255,0.55);">
                                        Data
                                    </div>
                                    <div style="margin-top:8px; font-family:'Syne','Segoe UI',Arial,sans-serif; font-size:20px; font-weight:700; color:#ffffff; line-height:1.2;">
                                        {{ $dataFormatada }}
                                    </div>
                                    <div style="margin-top:5px; font-size:12px; color:#6ee7b7; font-weight:600;">
                                        Pronta a utilizar
                                    </div>
                                </td>
                            </tr>
                        </table>

                        <!-- Linha 2: Horários em pills -->
                        @if ($horariosLista->isNotEmpty())
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%; margin-top:12px; border-collapse:collapse;">
                                <tr>
                                    <td class="acrylic-tile" style="padding:18px 20px; background-color:rgba(255,255,255,0.07); border:1px solid rgba(255,255,255,0.14); border-radius:16px;">
                                        <div style="margin-bottom:8px; font-size:10px; font-weight:700; letter-spacing:0.12em; text-transform:uppercase; color:rgba(255,255,255,0.55);">
                                            Horário(s) reservado(s)
                                        </div>
                                        <div>
                                            @foreach ($horariosLista as $horario)
                                                <span style="display:inline-block; margin:4px 8px 4px 0; padding:7px 14px; background-color:rgba(16,185,129,0.16); border:1px solid rgba(110,231,183,0.35); border-radius:999px; font-size:13px; font-weight:600; color:#ecfdf5; white-space:nowrap;">
                                                        {{ $horario->intervalo }}
                                                    </span>
                                            @endforeach
                                        </div>
                                    </td>
                                </tr>
                            </table>
                        @endif

                        <!-- Linha 3: Lotação e Finalidade (quando existirem) -->
                        @if (!empty($pessoas) || !empty($tipoUso))
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%; margin-top:12px; border-collapse:collapse;">
                                <tr>
                                    @if (!empty($pessoas))
                                        <td class="bento-cell acrylic-tile" width="{{ !empty($tipoUso) ? '48%' : '100%' }}" valign="top" style="padding:16px 20px; background-color:rgba(255,255,255,0.07); border:1px solid rgba(255,255,255,0.14); border-radius:16px;">
                                            <div style="font-size:10px; font-weight:700; letter-spacing:0.12em; text-transform:uppercase; color:rgba(255,255,255,0.55);">
                                                Lotação
                                            </div>
                                            <div style="margin-top:6px; font-size:15px; font-weight:600; color:#ffffff;">
                                                {{ $pessoas }} {{ (int) $pessoas === 1 ? 'pessoa' : 'pessoas' }}
                                            </div>
                                        </td>
                                    @endif

                                    @if (!empty($pessoas) && !empty($tipoUso))
                                        <td class="bento-spacer" width="12" style="width:12px; font-size:0; line-height:0;">&nbsp;</td>
                                    @endif

                                    @if (!empty($tipoUso))
                                        <td class="bento-cell acrylic-tile" width="{{ !empty($pessoas) ? '48%' : '100%' }}" valign="top" style="padding:16px 20px; background-color:rgba(255,255,255,0.07); border:1px solid rgba(255,255,255,0.14); border-radius:16px;">
                                            <div style="font-size:10px; font-weight:700; letter-spacing:0.12em; text-transform:uppercase; color:rgba(255,255,255,0.55);">
                                                Finalidade
                                            </div>
                                            <div style="margin-top:6px; font-size:15px; font-weight:600; color:#ffffff;">
                                                {{ $tipoUso }}
                                            </div>
                                        </td>
                                    @endif
                                </tr>
                            </table>
                        @endif

                        <!-- Nota em vidro -->
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%; margin-top:16px; border-collapse:collapse;">
                            <tr>
                                <td style="padding:14px 18px; background-color:rgba(16,185,129,0.12); border:1px solid rgba(110,231,183,0.28); border-radius:14px; font-size:13px; line-height:1.55; color:rgba(236,253,245,0.88);">
                                    Se não puderes comparecer, cancela o pedido em <strong>Minhas Reservas</strong> para libertar a sala para outros colegas.
                                </td>
                            </tr>
                        </table>

                        <!-- Botão CTA centrado a toda a largura -->
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%; margin-top:24px; margin-bottom:32px; border-collapse:collapse;">
                            <tr>
                                <td align="center" style="border-radius:999px; background-color:#ffffff; background-image:linear-gradient(135deg, #ffffff 0%, #dcfce7 100%); box-shadow:0 10px 28px rgba(16,185,129,0.24);">
                                    <a href="{{ route('reservas.minhas') }}" style="display:block; padding:15px 28px; font-size:12px; font-weight:700; letter-spacing:0.1em; text-transform:uppercase; color:#0b1f1a; text-decoration:none; border-radius:999px; text-align:center;">
                                        Ver minhas reservas &nbsp;&rarr;
                                    </a>
                                </td>
                            </tr>
                        </table>

                    </td>
                </tr>

                <!-- Rodapé -->
                <tr>
                    <td align="center" class="inner-pad" style="padding:22px 34px; border-top:1px solid rgba(255,255,255,0.10); background-color:rgba(0,0,0,0.16); border-radius:0 0 24px 24px;">
                        <p style="margin:0 0 6px 0; font-size:10px; letter-spacing:0.15em; text-transform:uppercase; color:rgba(255,255,255,0.58);">
                            © {{ date('Y') }} Universidade Fernando Pessoa · Gestão de Espaços
                        </p>
                        <p style="margin:0; font-size:11px; color:rgba(255,255,255,0.38);">
                            Email automático — não respondas a esta mensagem.
                        </p>
                    </td>
                </tr>

            </table>

        </td>
    </tr>
</table>

</body>
</html>

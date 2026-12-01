<?php
// Funções pequenas usadas em várias páginas.

/** Escapa texto antes de mostrar no HTML (evita que alguém injete código pela tela). */
function e(?string $texto): string
{
    return htmlspecialchars($texto ?? '', ENT_QUOTES, 'UTF-8');
}

/** 1234.5 → "R$ 1.234,50" */
function moeda($valor): string
{
    return 'R$ ' . number_format((float) $valor, 2, ',', '.');
}

/** "2026-11-29 14:30:00" → "29/11/2026" (ou "29/11/2026 14:30" com $comHora) */
function data_br(?string $data, bool $comHora = false): string
{
    if (!$data) {
        return '—';
    }
    return date($comHora ? 'd/m/Y H:i' : 'd/m/Y', strtotime($data));
}

/** "R$ 1.234,50", "1234,50" ou "1234.50" (digitado no formulário) → 1234.5 */
function valor_para_numero(?string $texto): float
{
    $texto = str_replace(['R$', ' '], '', $texto ?? '');
    if (str_contains($texto, ',')) {
        // formato brasileiro: ponto separa milhar, vírgula separa centavos
        $texto = str_replace(['.', ','], ['', '.'], $texto);
    }
    return is_numeric($texto) ? (float) $texto : 0.0;
}

/** 1234.5 → "1.234,50" (para preencher campos de valor) */
function numero_para_campo($valor): string
{
    return $valor === null || $valor === '' ? '' : number_format((float) $valor, 2, ',', '.');
}

/** "Allana Vitória Peres" → "AP" (usado no avatar redondo) */
function iniciais(string $nome): string
{
    $partes = preg_split('/\s+/', trim($nome));
    $primeira = mb_substr($partes[0] ?? '', 0, 1);
    $ultima = count($partes) > 1 ? mb_substr(end($partes), 0, 1) : '';
    return mb_strtoupper($primeira . $ultima);
}

/** Vai para outra página e para a execução desta. */
function redirecionar(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** Guarda uma mensagem para mostrar na próxima página. $tipo: sucesso, erro ou aviso. */
function flash(string $tipo, string $mensagem): void
{
    $_SESSION['flash'][] = ['tipo' => $tipo, 'mensagem' => $mensagem];
}

/** Mostra (e apaga) as mensagens guardadas com flash(). */
function mostrar_flash(): void
{
    foreach ($_SESSION['flash'] ?? [] as $f) {
        echo '<div class="alerta alerta-' . e($f['tipo']) . '" role="status">' . e($f['mensagem']) . '</div>';
    }
    unset($_SESSION['flash']);
}

/** Classe do selo colorido de cada status de venda. */
function classe_status(string $status): string
{
    return match ($status) {
        'Concluída' => 'selo-sucesso',
        'Pendente' => 'selo-aviso',
        'Cancelada' => 'selo-erro',
        default => 'selo-neutro',
    };
}

// ---------- Proteção contra envio de formulário de outro site (CSRF) ----------

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Coloque dentro de todo <form method="post">. */
function campo_csrf(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Chame no começo do tratamento de todo POST. */
function validar_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Formulário expirado. Volte, recarregue a página e tente de novo.');
    }
}

// ---------- Validação de documentos e e-mail ----------

/** "12.345.678/0001-90" → "12345678000190" */
function so_digitos(?string $texto): string
{
    return preg_replace('/\D/', '', $texto ?? '');
}

function email_valido(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/** Confere os dígitos verificadores do CNPJ. */
function cnpj_valido(string $cnpj): bool
{
    $cnpj = so_digitos($cnpj);
    if (strlen($cnpj) !== 14 || preg_match('/^(\d)\1{13}$/', $cnpj)) {
        return false;
    }
    foreach ([12, 13] as $posicao) {
        $pesos = $posicao === 12 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $soma = 0;
        for ($i = 0; $i < $posicao; $i++) {
            $soma += (int) $cnpj[$i] * $pesos[$i];
        }
        $resto = $soma % 11;
        $digito = $resto < 2 ? 0 : 11 - $resto;
        if ((int) $cnpj[$posicao] !== $digito) {
            return false;
        }
    }
    return true;
}

/** "12345678000190" → "12.345.678/0001-90" */
function formatar_cnpj(string $cnpj): string
{
    $d = so_digitos($cnpj);
    return strlen($d) === 14
        ? substr($d, 0, 2) . '.' . substr($d, 2, 3) . '.' . substr($d, 5, 3) . '/' . substr($d, 8, 4) . '-' . substr($d, 12, 2)
        : $cnpj;
}

/** Confere os dígitos verificadores do CPF. */
function cpf_valido(string $cpf): bool
{
    $cpf = so_digitos($cpf);
    if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
        return false;
    }
    foreach ([9, 10] as $posicao) {
        $soma = 0;
        for ($i = 0; $i < $posicao; $i++) {
            $soma += (int) $cpf[$i] * ($posicao + 1 - $i);
        }
        $digito = ($soma * 10) % 11 % 10;
        if ((int) $cpf[$posicao] !== $digito) {
            return false;
        }
    }
    return true;
}

/** "12345678900" → "123.456.789-00" */
function formatar_cpf(string $cpf): string
{
    $d = so_digitos($cpf);
    return strlen($d) === 11
        ? substr($d, 0, 3) . '.' . substr($d, 3, 3) . '.' . substr($d, 6, 3) . '-' . substr($d, 9, 2)
        : $cpf;
}

// ---------- Formulários e listas ----------

/** Mostra a mensagem de erro de um campo do formulário, se houver. */
function erro_campo(array $erros, string $campo): string
{
    return isset($erros[$campo]) ? '<span class="campo-erro">' . e($erros[$campo]) . '</span>' : '';
}

/**
 * Calcula a página atual da lista (lida de ?pagina=).
 * Devolve [pagina atual, total de páginas, quantos registros pular no SQL].
 */
function paginar(int $total, int $porPagina): array
{
    $paginas = max(1, (int) ceil($total / $porPagina));
    $pagina = min(max(1, (int) ($_GET['pagina'] ?? 1)), $paginas);
    return [$pagina, $paginas, ($pagina - 1) * $porPagina];
}

/** Rodapé da lista: "Mostrando 1–20 de 57 produtos" + botões de página (mantém os filtros da URL). */
function links_paginacao(int $pagina, int $paginas, int $total, int $porPagina, string $nomeItens): string
{
    $inicio = $total ? ($pagina - 1) * $porPagina + 1 : 0;
    $fim = min($pagina * $porPagina, $total);
    $link = function (int $numero) {
        return '?' . http_build_query(array_merge($_GET, ['pagina' => $numero]));
    };

    $html = '<div class="paginacao"><span>Mostrando ' . $inicio . '–' . $fim . ' de ' . $total . ' ' . e($nomeItens) . '</span>';
    if ($paginas > 1) {
        $html .= '<div class="paginacao-botoes">';
        if ($pagina > 1) {
            $html .= '<a href="' . e($link($pagina - 1)) . '">Anterior</a>';
        }
        for ($n = max(1, $pagina - 2); $n <= min($paginas, $pagina + 2); $n++) {
            $html .= $n === $pagina
                ? '<span class="atual" aria-current="page">' . $n . '</span>'
                : '<a href="' . e($link($n)) . '">' . $n . '</a>';
        }
        if ($pagina < $paginas) {
            $html .= '<a href="' . e($link($pagina + 1)) . '">Próxima</a>';
        }
        $html .= '</div>';
    }
    return $html . '</div>';
}

/** 12 → "#VD-0012" (número da venda mostrado nas telas) */
function numero_venda(int $id): string
{
    return sprintf('#VD-%04d', $id);
}

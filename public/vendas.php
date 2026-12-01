<?php
// Vendas (UC04 - Consultar vendas). Administrador vê todas; vendedor vê só as próprias.
// Filtros por período, vendedor, status e forma de pagamento, com resumo do que foi filtrado.

require __DIR__ . '/../includes/inicio.php';
$eu = exigir_login(['administrador', 'vendedor']);
$lojaId = empresa_id();
$ehAdmin = $eu['perfil'] === 'administrador';

// ---------- Filtros (vêm da URL) ----------
$filtro = [
    'q' => trim($_GET['q'] ?? ''),
    'periodo' => $_GET['periodo'] ?? 'mes',
    'de' => $_GET['de'] ?? '',
    'ate' => $_GET['ate'] ?? '',
    'vendedor' => (int) ($_GET['vendedor'] ?? 0),
    'status' => $_GET['status'] ?? '',
    'pagamento' => $_GET['pagamento'] ?? '',
];

$periodos = [
    'hoje' => 'Hoje',
    '7dias' => 'Últimos 7 dias',
    'mes' => 'Este mês',
    'mes_passado' => 'Mês passado',
    'todos' => 'Todo o período',
    'personalizado' => 'Personalizado',
];

// Converte o período escolhido em datas [início, fim] (fim incluído)
[$de, $ate] = match ($filtro['periodo']) {
    'hoje' => [date('Y-m-d'), date('Y-m-d')],
    '7dias' => [date('Y-m-d', strtotime('-6 days')), date('Y-m-d')],
    'mes_passado' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
    'todos' => [null, null],
    'personalizado' => [
        preg_match('/^\d{4}-\d{2}-\d{2}$/', $filtro['de']) ? $filtro['de'] : null,
        preg_match('/^\d{4}-\d{2}-\d{2}$/', $filtro['ate']) ? $filtro['ate'] : null,
    ],
    default => [date('Y-m-01'), date('Y-m-t')],
};

$where = ['v.empresa_id = ?'];
$params = [$lojaId];

if (!$ehAdmin) {
    $where[] = 've.usuario_id = ?'; // vendedor: só as próprias vendas
    $params[] = $eu['id'];
} elseif ($filtro['vendedor']) {
    $where[] = 'v.vendedor_id = ?';
    $params[] = $filtro['vendedor'];
}
if ($de) {
    $where[] = 'v.data_venda >= ?';
    $params[] = $de . ' 00:00:00';
}
if ($ate) {
    $where[] = 'v.data_venda <= ?';
    $params[] = $ate . ' 23:59:59';
}
if (in_array($filtro['status'], ['Concluída', 'Pendente', 'Cancelada'], true)) {
    $where[] = 'v.status = ?';
    $params[] = $filtro['status'];
}
if ($filtro['pagamento'] !== '') {
    $where[] = 'v.tipo_pagamento = ?';
    $params[] = $filtro['pagamento'];
}
if ($filtro['q'] !== '') {
    $numero = (int) so_digitos($filtro['q']);
    $where[] = '(c.nome LIKE ? OR v.id = ?)';
    $params[] = '%' . $filtro['q'] . '%';
    $params[] = $numero;
}
$whereSql = implode(' AND ', $where);
$joins = 'FROM venda v JOIN cliente c ON c.id = v.cliente_id JOIN vendedor ve ON ve.id = v.vendedor_id';

// ---------- Resumo do filtro ----------
$sql = db()->prepare(
    "SELECT COUNT(*) AS quantidade,
            COALESCE(SUM(CASE WHEN v.status <> 'Cancelada' THEN v.valor_total ELSE 0 END), 0) AS vendido,
            COALESCE(SUM(CASE WHEN v.status = 'Pendente' THEN v.valor_total - v.valor_entrada ELSE 0 END), 0) AS a_receber,
            COALESCE(SUM(CASE WHEN v.status = 'Cancelada' THEN 1 ELSE 0 END), 0) AS canceladas
     $joins WHERE $whereSql"
);
$sql->execute($params);
$resumo = $sql->fetch();
$total = (int) $resumo['quantidade'];

// ---------- Lista ----------
$porPagina = 15;
[$pagina, $paginas, $pular] = paginar($total, $porPagina);

$sql = db()->prepare(
    "SELECT v.*, c.nome AS cliente, ve.nome AS vendedor
     $joins WHERE $whereSql
     ORDER BY v.data_venda DESC, v.id DESC
     LIMIT $porPagina OFFSET $pular"
);
$sql->execute($params);
$vendas = $sql->fetchAll();

$vendedores = [];
if ($ehAdmin) {
    $sql = db()->prepare('SELECT id, nome FROM vendedor WHERE empresa_id = ? ORDER BY nome');
    $sql->execute([$lojaId]);
    $vendedores = $sql->fetchAll();
}

$titulo = 'Vendas';
$menuAtivo = 'vendas';
require __DIR__ . '/../includes/topo.php';
?>

<div class="cabecalho">
    <div>
        <h1>Vendas</h1>
        <p><?= $ehAdmin ? 'Controle e acompanhamento das vendas da loja' : 'Suas vendas' ?></p>
    </div>
    <div class="cabecalho-acoes">
        <a href="venda_nova.php" class="botao"><?= icone('mais', 16) ?>Nova venda</a>
    </div>
</div>

<form method="get" class="cartao barra-filtros">
    <span class="suave" aria-hidden="true"><?= icone('filtro') ?></span>
    <input class="entrada" type="search" name="q" value="<?= e($filtro['q']) ?>" placeholder="Cliente ou nº da venda" aria-label="Buscar" style="flex-grow: 2">
    <select class="entrada" name="periodo" aria-label="Período" id="filtro-periodo">
        <?php foreach ($periodos as $chave => $nome): ?>
            <option value="<?= $chave ?>" <?= $filtro['periodo'] === $chave ? 'selected' : '' ?>><?= e($nome) ?></option>
        <?php endforeach; ?>
    </select>
    <span id="datas-personalizadas" class="barra-filtros" style="padding: 0; flex: 2 1 340px; flex-wrap: nowrap" <?= $filtro['periodo'] === 'personalizado' ? '' : 'hidden' ?>>
        <input class="entrada" type="date" name="de" value="<?= e($filtro['de']) ?>" aria-label="De">
        <input class="entrada" type="date" name="ate" value="<?= e($filtro['ate']) ?>" aria-label="Até">
    </span>
    <?php if ($ehAdmin): ?>
        <select class="entrada" name="vendedor" aria-label="Vendedor">
            <option value="">Todos os vendedores</option>
            <?php foreach ($vendedores as $v): ?>
                <option value="<?= (int) $v['id'] ?>" <?= $filtro['vendedor'] === (int) $v['id'] ? 'selected' : '' ?>><?= e($v['nome']) ?></option>
            <?php endforeach; ?>
        </select>
    <?php endif; ?>
    <select class="entrada" name="status" aria-label="Status">
        <option value="">Todos os status</option>
        <?php foreach (['Concluída', 'Pendente', 'Cancelada'] as $s): ?>
            <option <?= $filtro['status'] === $s ? 'selected' : '' ?>><?= $s ?></option>
        <?php endforeach; ?>
    </select>
    <select class="entrada" name="pagamento" aria-label="Forma de pagamento">
        <option value="">Todas as formas</option>
        <?php foreach (['Dinheiro', 'Pix', 'Cartão de débito', 'Cartão de crédito', 'Crediário'] as $f): ?>
            <option <?= $filtro['pagamento'] === $f ? 'selected' : '' ?>><?= $f ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="botao botao-secundario">Filtrar</button>
    <a href="vendas.php" class="botao-link">Limpar</a>
</form>

<div class="grade-indicadores">
    <div class="cartao indicador">
        <span class="indicador-titulo">Total vendido no filtro</span>
        <span class="indicador-valor"><?= moeda($resumo['vendido']) ?></span>
        <span class="indicador-nota">sem contar canceladas</span>
    </div>
    <div class="cartao indicador">
        <span class="indicador-titulo">Vendas</span>
        <span class="indicador-valor"><?= $total ?></span>
        <span class="indicador-nota"><?= (int) $resumo['canceladas'] ?> cancelada(s)</span>
    </div>
    <div class="cartao indicador">
        <span class="indicador-titulo">A receber (crediário)</span>
        <span class="indicador-valor"><?= moeda($resumo['a_receber']) ?></span>
        <span class="indicador-nota atencao">saldo das vendas pendentes</span>
    </div>
</div>

<section class="cartao">
    <div class="tabela-rolagem">
        <table class="tabela">
            <thead><tr><th>Nº</th><th>Data</th><th>Cliente</th><?= $ehAdmin ? '<th>Vendedor</th>' : '' ?><th>Pagamento</th><th>Valor</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($vendas as $v): ?>
                <tr>
                    <td class="forte"><?= numero_venda((int) $v['id']) ?></td>
                    <td class="suave"><?= data_br($v['data_venda'], true) ?></td>
                    <td class="forte"><?= e($v['cliente']) ?></td>
                    <?php if ($ehAdmin): ?><td class="suave"><?= e($v['vendedor']) ?></td><?php endif; ?>
                    <td>
                        <?= e($v['tipo_pagamento']) ?>
                        <?php if ($v['status'] === 'Pendente'): ?>
                            <br><small class="texto-aviso">falta <?= moeda($v['valor_total'] - $v['valor_entrada']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td class="forte"><?= moeda($v['valor_total']) ?></td>
                    <td><span class="selo <?= classe_status($v['status']) ?>"><?= e($v['status']) ?></span></td>
                    <td><a href="venda.php?id=<?= (int) $v['id'] ?>">Ver detalhes</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$vendas): ?>
                <tr><td colspan="<?= $ehAdmin ? 8 : 7 ?>" class="tabela-vazia">Nenhuma venda encontrada com esses filtros.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= links_paginacao($pagina, $paginas, $total, $porPagina, 'vendas') ?>
</section>

<script>
    // Mostra os campos de data só quando o período é "Personalizado"
    document.getElementById('filtro-periodo').addEventListener('change', function () {
        document.getElementById('datas-personalizadas').hidden = this.value !== 'personalizado';
    });
</script>

<?php require __DIR__ . '/../includes/rodape.php'; ?>

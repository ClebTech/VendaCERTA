<?php
// Relatórios (UC10 - Consultar relatórios). Só o administrador da loja acessa.
// Escolhe o tipo, o período e (opcional) o vendedor; o relatório aparece na tela
// e pode ser impresso ou salvo em PDF pelo navegador (Ctrl + P).

require __DIR__ . '/../includes/inicio.php';
exigir_login(['administrador']);
$lojaId = empresa_id();

$tipos = [
    'vendas' => ['Relatório de vendas', 'vendas', 'Lista das vendas do período, com cliente, vendedor, forma de pagamento, valor e status.'],
    'metas' => ['Relatório de metas', 'metas', 'Meta, valor realizado e percentual atingido por vendedor no período.'],
    'pecas' => ['Peças mais vendidas', 'produtos', 'Ranking das peças por quantidade e valor vendido, com categoria e tamanho.'],
    'desempenho' => ['Desempenho da equipe', 'grafico', 'Total vendido, número de vendas, ticket médio e cancelamentos de cada vendedor.'],
    'crediario' => ['Crediário a receber', 'carteira', 'Vendas pendentes no crediário, com entrada paga e saldo de cada cliente.'],
    'clientes' => ['Clientes', 'clientes', 'Clientes que mais compraram no período e a data da última compra.'],
];

$tipo = isset($tipos[$_GET['tipo'] ?? '']) ? $_GET['tipo'] : '';
$valida = fn ($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d ?? '') ? $d : null;
$de = $valida($_GET['de'] ?? '') ?? date('Y-m-01');
$ate = $valida($_GET['ate'] ?? '') ?? date('Y-m-t');
if ($ate < $de) {
    [$de, $ate] = [$ate, $de];
}
$vendedorId = (int) ($_GET['vendedor'] ?? 0);

$sql = db()->prepare('SELECT id, nome FROM vendedor WHERE empresa_id = ? ORDER BY nome');
$sql->execute([$lojaId]);
$vendedores = $sql->fetchAll();
$nomeVendedor = $vendedorId ? (array_column($vendedores, 'nome', 'id')[$vendedorId] ?? '') : '';

// Filtro comum para as vendas do relatório
$filtroVenda = 'v.empresa_id = ? AND DATE(v.data_venda) BETWEEN ? AND ?';
$paramsVenda = [$lojaId, $de, $ate];
if ($vendedorId) {
    $filtroVenda .= ' AND v.vendedor_id = ?';
    $paramsVenda[] = $vendedorId;
}

$linhas = [];
$totais = [];

switch ($tipo) {
    case 'vendas':
        $sql = db()->prepare(
            "SELECT v.id, v.data_venda, c.nome AS cliente, ve.nome AS vendedor, v.tipo_pagamento, v.valor_total, v.valor_entrada, v.status
             FROM venda v JOIN cliente c ON c.id = v.cliente_id JOIN vendedor ve ON ve.id = v.vendedor_id
             WHERE $filtroVenda ORDER BY v.data_venda, v.id"
        );
        $sql->execute($paramsVenda);
        $linhas = $sql->fetchAll();
        $validas = array_filter($linhas, fn ($l) => $l['status'] !== 'Cancelada');
        $totais = [
            'vendido' => array_sum(array_column($validas, 'valor_total')),
            'quantidade' => count($validas),
            'canceladas' => count($linhas) - count($validas),
        ];
        break;

    case 'metas':
        $sql = db()->prepare(
            "SELECT ve.nome AS vendedor, m.periodo_inicio, m.periodo_fim, m.valor_estipulado,
                    (SELECT COALESCE(SUM(v.valor_total), 0) FROM venda v
                     WHERE v.vendedor_id = m.vendedor_id AND v.status <> 'Cancelada'
                       AND DATE(v.data_venda) BETWEEN m.periodo_inicio AND m.periodo_fim) AS realizado
             FROM meta m JOIN vendedor ve ON ve.id = m.vendedor_id
             WHERE m.empresa_id = ? AND m.periodo_inicio <= ? AND m.periodo_fim >= ?" . ($vendedorId ? ' AND m.vendedor_id = ?' : '') . '
             ORDER BY m.periodo_inicio, ve.nome'
        );
        $sql->execute($vendedorId ? [$lojaId, $ate, $de, $vendedorId] : [$lojaId, $ate, $de]);
        $linhas = $sql->fetchAll();
        $totais = ['meta' => array_sum(array_column($linhas, 'valor_estipulado')), 'realizado' => array_sum(array_column($linhas, 'realizado'))];
        break;

    case 'pecas':
        $sql = db()->prepare(
            "SELECT p.codigo, p.nome, p.categoria, p.tamanho, p.estoque,
                    SUM(i.quantidade) AS quantidade, SUM(i.subtotal) AS total
             FROM item_venda i JOIN venda v ON v.id = i.venda_id JOIN produto p ON p.id = i.produto_id
             WHERE $filtroVenda AND v.status <> 'Cancelada'
             GROUP BY p.id, p.codigo, p.nome, p.categoria, p.tamanho, p.estoque
             ORDER BY quantidade DESC, total DESC"
        );
        $sql->execute($paramsVenda);
        $linhas = $sql->fetchAll();
        $totais = ['quantidade' => array_sum(array_column($linhas, 'quantidade')), 'total' => array_sum(array_column($linhas, 'total'))];
        break;

    case 'desempenho':
        $sql = db()->prepare(
            "SELECT ve.nome AS vendedor,
                    COALESCE(SUM(CASE WHEN v.status <> 'Cancelada' THEN v.valor_total ELSE 0 END), 0) AS total,
                    COALESCE(SUM(CASE WHEN v.status <> 'Cancelada' THEN 1 ELSE 0 END), 0) AS quantidade,
                    COALESCE(SUM(CASE WHEN v.status = 'Cancelada' THEN 1 ELSE 0 END), 0) AS canceladas
             FROM vendedor ve
             LEFT JOIN venda v ON v.vendedor_id = ve.id AND DATE(v.data_venda) BETWEEN ? AND ?
             WHERE ve.empresa_id = ?" . ($vendedorId ? ' AND ve.id = ?' : '') . '
             GROUP BY ve.id, ve.nome
             ORDER BY total DESC'
        );
        $sql->execute($vendedorId ? [$de, $ate, $lojaId, $vendedorId] : [$de, $ate, $lojaId]);
        $linhas = $sql->fetchAll();
        $totais = ['total' => array_sum(array_column($linhas, 'total')), 'quantidade' => array_sum(array_column($linhas, 'quantidade'))];
        break;

    case 'crediario':
        // Todas as vendas pendentes (o saldo continua devido, seja de qual mês for)
        $sql = db()->prepare(
            "SELECT v.id, v.data_venda, c.nome AS cliente, c.contato, ve.nome AS vendedor, v.valor_total, v.valor_entrada
             FROM venda v JOIN cliente c ON c.id = v.cliente_id JOIN vendedor ve ON ve.id = v.vendedor_id
             WHERE v.empresa_id = ? AND v.status = 'Pendente'" . ($vendedorId ? ' AND v.vendedor_id = ?' : '') . '
             ORDER BY v.data_venda'
        );
        $sql->execute($vendedorId ? [$lojaId, $vendedorId] : [$lojaId]);
        $linhas = $sql->fetchAll();
        $totais = ['saldo' => array_sum(array_map(fn ($l) => $l['valor_total'] - $l['valor_entrada'], $linhas))];
        break;

    case 'clientes':
        $sql = db()->prepare(
            "SELECT c.nome, c.cpf, c.contato, COUNT(v.id) AS compras, SUM(v.valor_total) AS total, MAX(v.data_venda) AS ultima
             FROM venda v JOIN cliente c ON c.id = v.cliente_id
             WHERE $filtroVenda AND v.status <> 'Cancelada'
             GROUP BY c.id, c.nome, c.cpf, c.contato
             ORDER BY total DESC"
        );
        $sql->execute($paramsVenda);
        $linhas = $sql->fetchAll();
        $totais = ['total' => array_sum(array_column($linhas, 'total'))];
        break;
}

$titulo = $tipo ? $tipos[$tipo][0] : 'Relatórios';
$menuAtivo = 'relatorios';
require __DIR__ . '/../includes/topo.php';

/** Link de um cartão de relatório mantendo o período e o vendedor escolhidos. */
function link_relatorio(string $tipo, string $de, string $ate, int $vendedorId): string
{
    return 'relatorios.php?' . http_build_query(['tipo' => $tipo, 'de' => $de, 'ate' => $ate, 'vendedor' => $vendedorId ?: null]) . '#resultado';
}
?>

<div class="cabecalho nao-imprimir">
    <div>
        <h1>Relatórios</h1>
        <p>Relatórios do desempenho comercial da loja</p>
    </div>
</div>

<form method="get" class="cartao barra-filtros nao-imprimir">
    <input type="hidden" name="tipo" value="<?= e($tipo) ?>">
    <label class="campo" style="flex: 1 1 160px">De<input type="date" name="de" value="<?= e($de) ?>"></label>
    <label class="campo" style="flex: 1 1 160px">Até<input type="date" name="ate" value="<?= e($ate) ?>"></label>
    <label class="campo" style="flex: 2 1 220px">Vendedor
        <select name="vendedor">
            <option value="">Todos os vendedores</option>
            <?php foreach ($vendedores as $v): ?>
                <option value="<?= (int) $v['id'] ?>" <?= $vendedorId === (int) $v['id'] ? 'selected' : '' ?>><?= e($v['nome']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <button type="submit" class="botao botao-secundario" style="align-self: flex-end"><?= $tipo ? 'Atualizar relatório' : 'Aplicar' ?></button>
</form>

<div class="grade-relatorios nao-imprimir">
    <?php foreach ($tipos as $chave => [$nome, $icone, $descricao]): ?>
        <a href="<?= e(link_relatorio($chave, $de, $ate, $vendedorId)) ?>" class="cartao cartao-relatorio<?= $chave === $tipo ? ' ativo' : '' ?>">
            <span class="cartao-relatorio-titulo"><span class="icone-redondo"><?= icone($icone) ?></span><?= e($nome) ?></span>
            <span class="suave"><?= e($descricao) ?></span>
            <span class="botao-link"><?= $chave === $tipo ? 'Relatório aberto abaixo' : 'Gerar relatório' ?></span>
        </a>
    <?php endforeach; ?>
</div>

<?php if ($tipo): ?>
    <section class="cartao relatorio" id="resultado">
        <div class="cartao-topo">
            <div>
                <h2><?= e($tipos[$tipo][0]) ?></h2>
                <p class="suave" style="margin: 4px 0 0; font-size: 14px">
                    <?= e($_SESSION['empresa']['razao_social'] ?? '') ?> ·
                    <?= $tipo === 'crediario' ? 'todas as vendas pendentes' : 'de ' . data_br($de) . ' a ' . data_br($ate) ?>
                    <?= $nomeVendedor ? ' · vendedor(a) ' . e($nomeVendedor) : '' ?>
                    · gerado em <?= date('d/m/Y H:i') ?>
                </p>
            </div>
            <button type="button" class="botao botao-contorno nao-imprimir" onclick="window.print()">Imprimir / salvar em PDF</button>
        </div>

        <div class="tabela-rolagem">
            <table class="tabela">
                <?php if ($tipo === 'vendas'): ?>
                    <thead><tr><th>Nº</th><th>Data</th><th>Cliente</th><th>Vendedor</th><th>Pagamento</th><th class="direita">Valor</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($linhas as $l): ?>
                        <tr>
                            <td class="forte"><?= numero_venda((int) $l['id']) ?></td>
                            <td><?= data_br($l['data_venda'], true) ?></td>
                            <td><?= e($l['cliente']) ?></td>
                            <td><?= e($l['vendedor']) ?></td>
                            <td><?= e($l['tipo_pagamento']) ?></td>
                            <td class="direita"><?= moeda($l['valor_total']) ?></td>
                            <td><span class="selo <?= classe_status($l['status']) ?>"><?= e($l['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><td colspan="5"><?= $totais['quantidade'] ?> venda(s) válidas · <?= $totais['canceladas'] ?> cancelada(s)</td><td class="direita"><?= moeda($totais['vendido']) ?></td><td></td></tr></tfoot>

                <?php elseif ($tipo === 'metas'): ?>
                    <thead><tr><th>Vendedor</th><th>Período</th><th class="direita">Meta</th><th class="direita">Realizado</th><th class="direita">% atingido</th></tr></thead>
                    <tbody>
                    <?php foreach ($linhas as $l): ?>
                        <?php $pct = (int) round($l['realizado'] / $l['valor_estipulado'] * 100); ?>
                        <tr>
                            <td class="forte"><?= e($l['vendedor']) ?></td>
                            <td><?= data_br($l['periodo_inicio']) ?> a <?= data_br($l['periodo_fim']) ?></td>
                            <td class="direita"><?= moeda($l['valor_estipulado']) ?></td>
                            <td class="direita"><?= moeda($l['realizado']) ?></td>
                            <td class="direita forte <?= $pct >= 100 ? 'texto-sucesso' : '' ?>"><?= $pct ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><td colspan="2">Total</td><td class="direita"><?= moeda($totais['meta']) ?></td><td class="direita"><?= moeda($totais['realizado']) ?></td>
                        <td class="direita"><?= $totais['meta'] > 0 ? round($totais['realizado'] / $totais['meta'] * 100) . '%' : '—' ?></td></tr></tfoot>

                <?php elseif ($tipo === 'pecas'): ?>
                    <thead><tr><th>#</th><th>Peça</th><th>Categoria</th><th>Tam.</th><th class="centro">Qtd. vendida</th><th class="direita">Valor vendido</th><th class="centro">Estoque atual</th></tr></thead>
                    <tbody>
                    <?php foreach ($linhas as $i => $l): ?>
                        <tr>
                            <td class="suave"><?= $i + 1 ?></td>
                            <td class="forte"><?= e($l['nome']) ?><?= $l['codigo'] ? ' <small class="suave">' . e($l['codigo']) . '</small>' : '' ?></td>
                            <td><?= e($l['categoria'] ?: '—') ?></td>
                            <td><?= e($l['tamanho'] ?: '—') ?></td>
                            <td class="centro"><?= (int) $l['quantidade'] ?></td>
                            <td class="direita"><?= moeda($l['total']) ?></td>
                            <td class="centro"><?= (int) $l['estoque'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><td colspan="4">Total</td><td class="centro"><?= (int) $totais['quantidade'] ?></td><td class="direita"><?= moeda($totais['total']) ?></td><td></td></tr></tfoot>

                <?php elseif ($tipo === 'desempenho'): ?>
                    <thead><tr><th>Vendedor</th><th class="direita">Total vendido</th><th class="centro">Vendas</th><th class="direita">Ticket médio</th><th class="centro">Canceladas</th></tr></thead>
                    <tbody>
                    <?php foreach ($linhas as $l): ?>
                        <tr>
                            <td class="forte"><?= e($l['vendedor']) ?></td>
                            <td class="direita"><?= moeda($l['total']) ?></td>
                            <td class="centro"><?= (int) $l['quantidade'] ?></td>
                            <td class="direita"><?= moeda($l['quantidade'] ? $l['total'] / $l['quantidade'] : 0) ?></td>
                            <td class="centro"><?= (int) $l['canceladas'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><td>Total</td><td class="direita"><?= moeda($totais['total']) ?></td><td class="centro"><?= (int) $totais['quantidade'] ?></td>
                        <td class="direita"><?= moeda($totais['quantidade'] ? $totais['total'] / $totais['quantidade'] : 0) ?></td><td></td></tr></tfoot>

                <?php elseif ($tipo === 'crediario'): ?>
                    <thead><tr><th>Nº</th><th>Data</th><th>Cliente</th><th>Contato</th><th>Vendedor</th><th class="direita">Total</th><th class="direita">Entrada</th><th class="direita">Saldo</th></tr></thead>
                    <tbody>
                    <?php foreach ($linhas as $l): ?>
                        <tr>
                            <td class="forte"><a href="venda.php?id=<?= (int) $l['id'] ?>"><?= numero_venda((int) $l['id']) ?></a></td>
                            <td><?= data_br($l['data_venda']) ?></td>
                            <td><?= e($l['cliente']) ?></td>
                            <td><?= e($l['contato'] ?: '—') ?></td>
                            <td><?= e($l['vendedor']) ?></td>
                            <td class="direita"><?= moeda($l['valor_total']) ?></td>
                            <td class="direita"><?= moeda($l['valor_entrada']) ?></td>
                            <td class="direita forte texto-aviso"><?= moeda($l['valor_total'] - $l['valor_entrada']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><td colspan="7">Total a receber</td><td class="direita"><?= moeda($totais['saldo']) ?></td></tr></tfoot>

                <?php elseif ($tipo === 'clientes'): ?>
                    <thead><tr><th>#</th><th>Cliente</th><th>CPF</th><th>Contato</th><th class="centro">Compras</th><th class="direita">Total comprado</th><th>Última compra</th></tr></thead>
                    <tbody>
                    <?php foreach ($linhas as $i => $l): ?>
                        <tr>
                            <td class="suave"><?= $i + 1 ?></td>
                            <td class="forte"><?= e($l['nome']) ?></td>
                            <td><?= e($l['cpf'] ?? '—') ?></td>
                            <td><?= e($l['contato'] ?: '—') ?></td>
                            <td class="centro"><?= (int) $l['compras'] ?></td>
                            <td class="direita"><?= moeda($l['total']) ?></td>
                            <td><?= data_br($l['ultima']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><td colspan="5">Total</td><td class="direita"><?= moeda($totais['total']) ?></td><td></td></tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
        <?php if (!$linhas): ?>
            <p class="tabela-vazia" style="margin: 0">Nenhum dado encontrado para esse filtro.</p>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../includes/rodape.php'; ?>

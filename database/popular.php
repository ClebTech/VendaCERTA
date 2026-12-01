<?php
// =====================================================================
// VendaCerta - popula o banco com dados de DEMONSTRAÇÃO para testes.
//
// Como rodar (com o Docker ligado), na pasta do projeto:
//     docker exec vendacerta_app php database/popular.php
//
// O que cria (as datas são sempre relativas a HOJE):
//   Loja Exemplo Moda (a do seed.sql, login clebson@lojaexemplo.com / 123456):
//     - mais vendedores com acesso ao sistema
//     - ~45 produtos (com tamanhos, alguns com estoque baixo e alguns inativos)
//     - ~40 clientes com CPF válido
//     - vendas dos últimos 6 meses (várias formas de pagamento, crediário
//       pendente e quitado, algumas canceladas)
//     - metas mensais de cada vendedor
//   Boutique Modelo (segunda loja, para testar o isolamento entre lojas):
//     - login ana@boutiquemodelo.com / 123456, com poucos produtos, clientes e vendas
//
// Todas as senhas criadas: 123456. Só roda se a loja de exemplo ainda não foi populada.
// =====================================================================

if (PHP_SAPI !== 'cli') {
    exit('Este script roda só pelo terminal.');
}

require __DIR__ . '/../includes/conexao.php';
require __DIR__ . '/../includes/funcoes.php';

mt_srand(2026); // sempre os mesmos dados "aleatórios" a cada vez que roda
$pdo = db();
$senha = password_hash('123456', PASSWORD_DEFAULT);

function sortear(array $lista)
{
    return $lista[mt_rand(0, count($lista) - 1)];
}

/** Gera um CPF válido (com dígitos verificadores corretos), já formatado. */
function cpf_aleatorio(): string
{
    $n = [];
    for ($i = 0; $i < 9; $i++) {
        $n[] = mt_rand(0, 9);
    }
    foreach ([10, 11] as $peso) {
        $soma = 0;
        foreach ($n as $i => $d) {
            $soma += $d * ($peso - $i);
        }
        $n[] = ($soma * 10) % 11 % 10;
    }
    return formatar_cpf(implode('', $n));
}

function telefone(): string
{
    return sprintf('(38) 9%04d-%04d', mt_rand(1000, 9999), mt_rand(0, 9999));
}

// ---------------------------------------------------------------------
// 1. Encontra a loja de exemplo (criada pelo seed.sql)
// ---------------------------------------------------------------------
$loja = $pdo->query("SELECT id FROM empresa WHERE cnpj = '11.222.333/0001-81'")->fetchColumn();
if (!$loja) {
    exit("Loja de exemplo não encontrada. Recrie o banco (docker compose down -v / up -d) e rode de novo.\n");
}
$jaTem = $pdo->prepare('SELECT COUNT(*) FROM venda WHERE empresa_id = ?');
$jaTem->execute([$loja]);
if ($jaTem->fetchColumn() > 20) {
    exit("A loja de exemplo já tem vendas: os dados de demonstração já foram criados.\n"
        . "Para começar do zero: docker compose down -v, docker compose up -d e rode este script de novo.\n");
}

$pdo->beginTransaction();

// ---------------------------------------------------------------------
// 2. Vendedores (usuários com perfil vendedor + cadastro de vendedor)
// ---------------------------------------------------------------------
$novosVendedores = [
    ['Gabriela Viana', 'gabriela@lojaexemplo.com', true],
    ['Bruno Lima', 'bruno@lojaexemplo.com', true],
    ['Paulo Nunes', null, true],   // vendedor sem acesso ao sistema
];
$insereUsuario = $pdo->prepare("INSERT INTO usuario (empresa_id, nome, perfil, email, senha, status) VALUES (?, ?, 'vendedor', ?, ?, ?)");
$insereVendedor = $pdo->prepare('INSERT INTO vendedor (empresa_id, usuario_id, nome, contato, status) VALUES (?, ?, ?, ?, ?)');
foreach ($novosVendedores as [$nome, $email, $ativo]) {
    $usuarioId = null;
    if ($email) {
        $insereUsuario->execute([$loja, $nome, $email, $senha, $ativo ? 1 : 0]);
        $usuarioId = $pdo->lastInsertId();
    }
    $insereVendedor->execute([$loja, $usuarioId, $nome, telefone(), $ativo ? 1 : 0]);
}

$sql = $pdo->prepare('SELECT id, nome, status FROM vendedor WHERE empresa_id = ?');
$sql->execute([$loja]);
$vendedores = $sql->fetchAll();
// Peso de cada vendedor nas vendas (os melhores vendem mais). O inativo só vendeu nos meses mais antigos.
$pesoVendedor = ['Allana Vitória' => 5, 'Gabriela Viana' => 4, 'Bruno Lima' => 3, 'Paulo Nunes' => 2, 'Rafael Lima' => 3];

// ---------------------------------------------------------------------
// 3. Produtos (peças de roupa com tamanhos)
// ---------------------------------------------------------------------
$catalogo = [
    // [código base, nome, categoria, preço, tamanhos]
    ['CAM-01', 'Camiseta básica algodão', 'Camisetas', 39.90, ['P', 'M', 'G', 'GG']],
    ['CAM-02', 'Camiseta polo piquet', 'Camisetas', 79.90, ['M', 'G', 'GG']],
    ['CAM-03', 'Camiseta estampada', 'Camisetas', 59.90, ['P', 'M', 'G']],
    ['BLU-01', 'Blusa de alcinha', 'Blusas', 49.90, ['P', 'M', 'G']],
    ['BLU-02', 'Blusa manga longa canelada', 'Blusas', 69.90, ['P', 'M']],
    ['CAL-01', 'Calça jeans slim', 'Calças', 139.90, ['38', '40', '42', '44']],
    ['CAL-02', 'Calça wide leg alfaiataria', 'Calças', 159.90, ['36', '38', '40']],
    ['CAL-03', 'Calça moletom jogger', 'Calças', 99.90, ['P', 'M', 'G']],
    ['BER-01', 'Bermuda sarja', 'Shorts e bermudas', 89.90, ['40', '42', '44']],
    ['SHO-01', 'Short jeans destroyed', 'Shorts e bermudas', 79.90, ['36', '38', '40']],
    ['SAI-01', 'Saia midi plissada', 'Saias', 119.90, ['P', 'M', 'G']],
    ['VES-01', 'Vestido floral midi', 'Vestidos', 169.90, ['P', 'M', 'G']],
    ['VES-02', 'Vestido tubinho preto', 'Vestidos', 149.90, ['P', 'M']],
    ['JAQ-01', 'Jaqueta corta-vento', 'Jaquetas e casacos', 189.90, ['M', 'G']],
    ['JAQ-02', 'Jaqueta jeans', 'Jaquetas e casacos', 219.90, ['P', 'M', 'G']],
    ['MOL-01', 'Moletom canguru', 'Jaquetas e casacos', 149.90, ['M', 'G', 'GG']],
    ['INT-01', 'Kit 3 cuecas boxer', 'Moda íntima', 59.90, ['M', 'G']],
    ['ACE-01', 'Boné aba curva', 'Acessórios', 49.90, ['Único']],
    ['ACE-02', 'Cinto de couro', 'Acessórios', 69.90, ['Único']],
];
$insereProduto = $pdo->prepare(
    'INSERT INTO produto (empresa_id, codigo, nome, categoria, tamanho, preco_venda, estoque, descricao, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
$produtos = [];
foreach ($catalogo as [$codigo, $nome, $categoria, $preco, $tamanhos]) {
    foreach ($tamanhos as $tamanho) {
        $estoque = mt_rand(1, 10) <= 2 ? mt_rand(0, 3) : mt_rand(6, 40); // ~20% com estoque baixo
        $ativo = mt_rand(1, 25) === 1 ? 0 : 1;                           // poucos inativos
        $insereProduto->execute([$loja, $codigo . '-' . $tamanho, $nome, $categoria, $tamanho, $preco, $estoque, null, $ativo]);
        $produtos[] = ['id' => $pdo->lastInsertId(), 'preco' => $preco, 'peso' => $preco < 80 ? 3 : ($preco < 150 ? 2 : 1)];
    }
}

// ---------------------------------------------------------------------
// 4. Clientes
// ---------------------------------------------------------------------
$nomes = ['Ana', 'Beatriz', 'Camila', 'Daniela', 'Eduarda', 'Fernanda', 'Giovana', 'Helena', 'Isabela', 'Júlia', 'Larissa', 'Letícia',
    'Mariana', 'Natália', 'Patrícia', 'Rafaela', 'Sabrina', 'Vitória', 'André', 'Carlos', 'Diego', 'Felipe', 'Gustavo', 'Henrique',
    'João', 'Lucas', 'Marcos', 'Mateus', 'Pedro', 'Rodrigo', 'Thiago', 'Vinícius'];
$sobrenomes = ['Silva', 'Santos', 'Oliveira', 'Souza', 'Pereira', 'Costa', 'Rodrigues', 'Almeida', 'Nascimento', 'Lima', 'Araújo',
    'Fernandes', 'Carvalho', 'Gomes', 'Martins', 'Rocha', 'Ribeiro', 'Alves', 'Mendes', 'Barbosa'];
$ruas = ['Rua Cônego Ramiro Leite', 'Rua Coronel Serrão', 'Avenida Deputado Cyro dos Anjos', 'Rua São Francisco', 'Rua Tiradentes',
    'Rua Sete de Setembro', 'Avenida Brasil', 'Rua Getúlio Vargas'];
$bairros = ['Centro', 'Alto dos Poções', 'Bom Jardim', 'Brejo do Amparo', 'São Miguel', 'Tejuco', 'Cidade Nova'];
$cidades = ['Januária', 'Januária', 'Januária', 'Januária', 'Pedras de Maria da Cruz', 'Itacarambi', 'Montes Claros'];

$insereCliente = $pdo->prepare(
    'INSERT INTO cliente (empresa_id, nome, cpf, contato, endereco, numero, bairro, cidade, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
$clientes = [];
$usados = [];
while (count($clientes) < 40) {
    $nome = sortear($nomes) . ' ' . sortear($sobrenomes);
    if (isset($usados[$nome])) {
        continue;
    }
    $usados[$nome] = true;
    $semCpf = mt_rand(1, 8) === 1; // alguns clientes sem CPF
    $insereCliente->execute([
        $loja, $nome, $semCpf ? null : cpf_aleatorio(), telefone(), sortear($ruas), (string) mt_rand(10, 999),
        sortear($bairros), sortear($cidades), mt_rand(1, 20) === 1 ? 0 : 1,
    ]);
    $clientes[] = $pdo->lastInsertId();
}

// ---------------------------------------------------------------------
// 5. Vendas dos últimos 6 meses
// ---------------------------------------------------------------------
$insereVenda = $pdo->prepare(
    'INSERT INTO venda (empresa_id, cliente_id, vendedor_id, data_venda, valor_total, tipo_pagamento, status, valor_entrada) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
);
$insereItem = $pdo->prepare('INSERT INTO item_venda (venda_id, produto_id, quantidade, valor_unitario, subtotal) VALUES (?, ?, ?, ?, ?)');

/** Escolhe um item de uma lista levando em conta o campo "peso". */
function sortear_com_peso(array $lista): array
{
    $total = array_sum(array_column($lista, 'peso'));
    $r = mt_rand(1, $total);
    foreach ($lista as $item) {
        $r -= $item['peso'];
        if ($r <= 0) {
            return $item;
        }
    }
    return end($lista);
}

$formas = [['Pix', 35], ['Cartão de crédito', 25], ['Cartão de débito', 15], ['Dinheiro', 10], ['Crediário', 15]];
$formasComPeso = array_map(fn ($f) => ['nome' => $f[0], 'peso' => $f[1]], $formas);

$hoje = new DateTime('today');
$inicio = (new DateTime('first day of -5 month'))->setTime(0, 0);
$totalVendas = 0;

for ($dia = clone $inicio; $dia <= $hoje; $dia->modify('+1 day')) {
    $diasAtras = (int) $dia->diff($hoje)->days;
    $diaSemana = (int) $dia->format('N'); // 1 = segunda ... 7 = domingo
    if ($diaSemana === 7) {
        continue; // loja fechada no domingo
    }
    $mes = (int) $dia->format('n');
    $quantidadeDia = mt_rand(0, $diaSemana === 6 ? 5 : 3) + ($mes === 12 || $mes === 5 ? 1 : 0); // sábado, Natal e Dia das Mães vendem mais

    for ($v = 0; $v < $quantidadeDia; $v++) {
        // Vendedor: o Rafael (hoje inativo) só vendeu há mais de 60 dias
        $candidatos = [];
        foreach ($vendedores as $ve) {
            if (!$ve['status'] && $diasAtras < 60) {
                continue;
            }
            $candidatos[] = $ve + ['peso' => $pesoVendedor[$ve['nome']] ?? 2];
        }
        $vendedor = sortear_com_peso($candidatos);

        // Peças
        $itens = [];
        $qtdItens = mt_rand(1, 10) <= 6 ? 1 : mt_rand(2, 4);
        for ($i = 0; $i < $qtdItens; $i++) {
            $p = sortear_com_peso($produtos);
            $itens[$p['id']] = ['preco' => $p['preco'], 'quantidade' => ($itens[$p['id']]['quantidade'] ?? 0) + (mt_rand(1, 5) === 1 ? 2 : 1)];
        }
        $total = 0;
        foreach ($itens as $item) {
            $total += $item['preco'] * $item['quantidade'];
        }

        // Pagamento e status
        $forma = sortear_com_peso($formasComPeso)['nome'];
        $entrada = 0;
        $status = 'Concluída';
        if ($forma === 'Crediário') {
            $entrada = round($total * sortear([0, 0.1, 0.2, 0.3, 0.4]), 2);
            // Crediário antigo quase sempre já foi quitado; o recente ainda está pendente
            $status = ($diasAtras > 45 && mt_rand(1, 10) <= 8) ? 'Concluída' : 'Pendente';
        }
        if (mt_rand(1, 30) === 1) {
            $status = 'Cancelada';
        }

        $data = $dia->format('Y-m-d') . sprintf(' %02d:%02d:00', mt_rand(9, 18), mt_rand(0, 59));
        $insereVenda->execute([$loja, sortear($clientes), $vendedor['id'], $data, round($total, 2), $forma, $status, $entrada]);
        $vendaId = $pdo->lastInsertId();
        foreach ($itens as $produtoId => $item) {
            $insereItem->execute([$vendaId, $produtoId, $item['quantidade'], $item['preco'], round($item['preco'] * $item['quantidade'], 2)]);
        }
        $totalVendas++;
    }
}

// ---------------------------------------------------------------------
// 6. Metas mensais (6 meses + mês atual) para cada vendedor ativo
// ---------------------------------------------------------------------
$insereMeta = $pdo->prepare('INSERT INTO meta (empresa_id, vendedor_id, periodo_inicio, periodo_fim, valor_estipulado) VALUES (?, ?, ?, ?, ?)');
$metaBase = ['Allana Vitória' => 2300, 'Gabriela Viana' => 1900, 'Bruno Lima' => 1500, 'Paulo Nunes' => 1000, 'Rafael Lima' => 1400];
for ($m = 5; $m >= 0; $m--) {
    $primeiro = date('Y-m-01', strtotime("first day of -$m month"));
    $ultimo = date('Y-m-t', strtotime($primeiro));
    foreach ($vendedores as $ve) {
        if (!$ve['status'] && $m < 2) {
            continue; // inativo não tem meta nos últimos meses
        }
        $valor = round(($metaBase[$ve['nome']] ?? 1500) * (mt_rand(80, 125) / 100), -2);
        $insereMeta->execute([$loja, $ve['id'], $primeiro, $ultimo, $valor]);
    }
}

// ---------------------------------------------------------------------
// 7. Segunda loja (para testar que uma loja não vê os dados da outra)
// ---------------------------------------------------------------------
$pdo->prepare('INSERT INTO empresa (razao_social, cnpj, telefone, email, endereco, cor_primaria, cor_secundaria) VALUES (?, ?, ?, ?, ?, ?, ?)')
    ->execute(['Boutique Modelo ME', '11.444.777/0001-61', '(38) 3621-2222', 'contato@boutiquemodelo.com', 'Praça Tiradentes, 45 - Centro, Januária', '#BE185D', '#1F2937']);
$loja2 = $pdo->lastInsertId();
$pdo->prepare("INSERT INTO usuario (empresa_id, nome, perfil, email, senha) VALUES (?, 'Ana Ribeiro', 'administrador', 'ana@boutiquemodelo.com', ?)")->execute([$loja2, $senha]);
$pdo->prepare("INSERT INTO usuario (empresa_id, nome, perfil, email, senha) VALUES (?, 'Carla Dias', 'vendedor', 'carla@boutiquemodelo.com', ?)")->execute([$loja2, $senha]);
$insereVendedor->execute([$loja2, $pdo->lastInsertId(), 'Carla Dias', telefone(), 1]);
$vendedor2 = $pdo->lastInsertId();
$produtos2 = [];
foreach ([['BOU-01', 'Vestido longo de festa', 'Vestidos', 389.90, 'M'], ['BOU-02', 'Blazer alfaiataria', 'Jaquetas e casacos', 299.90, 'P'], ['BOU-03', 'Blusa de seda', 'Blusas', 179.90, 'M']] as $p) {
    $insereProduto->execute([$loja2, $p[0], $p[1], $p[2], $p[4], $p[3], mt_rand(3, 10), null, 1]);
    $produtos2[] = [$pdo->lastInsertId(), $p[3]];
}
$clientes2 = [];
foreach (['Renata Moura', 'Simone Teixeira', 'Cláudia Prado'] as $nome) {
    $insereCliente->execute([$loja2, $nome, cpf_aleatorio(), telefone(), 'Rua das Flores', '10', 'Centro', 'Januária', 1]);
    $clientes2[] = $pdo->lastInsertId();
}
for ($i = 0; $i < 8; $i++) {
    [$produtoId, $preco] = sortear($produtos2);
    $data = date('Y-m-d H:i:s', strtotime('-' . mt_rand(0, 50) . ' days 14:00'));
    $insereVenda->execute([$loja2, sortear($clientes2), $vendedor2, $data, $preco, 'Pix', 'Concluída', 0]);
    $insereItem->execute([$pdo->lastInsertId(), $produtoId, 1, $preco, $preco]);
}

$pdo->commit();

echo "Dados de demonstração criados!\n";
echo "  Loja Exemplo Moda: " . count($produtos) . " produtos, " . count($clientes) . " clientes, $totalVendas vendas, metas de 6 meses.\n";
echo "  Boutique Modelo: 3 produtos, 3 clientes, 8 vendas.\n\n";
echo "Logins (senha 123456 em todos):\n";
echo "  clebson@lojaexemplo.com   administrador da Loja Exemplo\n";
echo "  allana@lojaexemplo.com    vendedora (também gabriela@ e bruno@lojaexemplo.com)\n";
echo "  ana@boutiquemodelo.com    administradora da Boutique Modelo (outra loja)\n";
echo "  carla@boutiquemodelo.com  vendedora da Boutique Modelo\n";

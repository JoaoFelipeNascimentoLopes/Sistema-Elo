<?php
require_once __DIR__ . '/../../../auth/access.php';
$usuarioAtual = appRequirePage('estoque.relatorios/categoria-estoque');
$reportConfig = [
    'module' => 'estoque',
    'navbar' => __DIR__ . '/../../../components/estoque/navbar-estoque.php',
    'sidebar' => __DIR__ . '/../../../components/estoque/sidebar-estoque.php',
    'file' => 'categoria-estoque.php',
    'title' => 'Relatório de Categorias de Estoque',
    'pageTitle' => 'Categorias de Estoque',
    'singular' => 'categoria',
    'plural' => 'categorias',
    'downloadName' => 'relatorio-categorias-estoque.pdf',
    'select' => "SELECT c.idCategoriaEstoque, c.nomeCategoria, c.descricaoCategoria, c.tipoCategoria,
                        CASE WHEN c.controlaValidade = 1 THEN 'Sim' ELSE 'Não' END AS controlaValidadeTexto,
                        CASE WHEN c.itemControlado = 1 THEN 'Sim' ELSE 'Não' END AS itemControladoTexto,
                        c.ativo, c.criadoEm, c.atualizadoEm,
                        criador.idUsuario AS criadoPorId, criador.nomeCompleto AS criadoPor,
                        alterador.idUsuario AS alteradoPorId, alterador.nomeCompleto AS alteradoPor",
    'from' => 'FROM tbCategoriaEstoque c
               INNER JOIN tbUsuario criador ON criador.idUsuario = c.idUsuarioCriacao
               LEFT JOIN tbUsuario alterador ON alterador.idUsuario = c.idUsuarioAlteracao',
    'filters' => [
        'nomeCategoria' => ['label' => 'Nome da categoria', 'type' => 'text', 'sql' => 'c.nomeCategoria'],
        'tipoCategoria' => ['label' => 'Perfil / tipo', 'type' => 'option', 'sql' => 'c.tipoCategoria', 'options' => [
            'Insumo Geral' => 'Insumo Geral',
            'Medicamento' => 'Medicamento',
            'Alimento' => 'Alimento',
            'Higiene / Limpeza' => 'Higiene / Limpeza',
            'Vestuário / Enxoval' => 'Vestuário / Enxoval',
            'Material de Enfermagem' => 'Material de Enfermagem',
        ]],
        'descricaoCategoria' => ['label' => 'Descrição', 'type' => 'text', 'sql' => 'c.descricaoCategoria'],
        'controlaValidade' => ['label' => 'Controla validade / lote', 'type' => 'option', 'sql' => 'c.controlaValidade', 'options' => [
            '1' => 'Sim',
            '0' => 'Não',
        ]],
        'itemControlado' => ['label' => 'Itens controlados', 'type' => 'option', 'sql' => 'c.itemControlado', 'options' => [
            '1' => 'Sim',
            '0' => 'Não',
        ]],
        'status' => ['label' => 'Status', 'type' => 'option', 'sql' => 'c.ativo', 'options' => [
            '1' => 'Ativa',
            '0' => 'Inativa',
        ]],
        'criadoEm' => ['label' => 'Data do cadastro', 'type' => 'date', 'sql' => 'DATE(c.criadoEm)'],
    ],
    'columns' => [
        'id' => ['label' => 'ID', 'sql' => 'c.idCategoriaEstoque', 'value' => 'idCategoriaEstoque'],
        'nomeCategoria' => ['label' => 'Categoria', 'sql' => 'c.nomeCategoria', 'value' => 'nomeCategoria'],
        'tipoCategoria' => ['label' => 'Perfil / tipo', 'sql' => 'c.tipoCategoria', 'value' => 'tipoCategoria'],
        'descricaoCategoria' => ['label' => 'Descrição', 'sql' => 'c.descricaoCategoria', 'value' => 'descricaoCategoria'],
        'controlaValidade' => ['label' => 'Controla validade / lote', 'sql' => 'c.controlaValidade', 'value' => 'controlaValidadeTexto'],
        'itemControlado' => ['label' => 'Itens controlados', 'sql' => 'c.itemControlado', 'value' => 'itemControladoTexto'],
        'status' => ['label' => 'Status', 'sql' => 'c.ativo', 'value' => 'ativo', 'format' => 'status'],
        'criadoEm' => ['label' => 'Data do cadastro', 'sql' => 'c.criadoEm', 'value' => 'criadoEm', 'format' => 'datetime'],
        'criadoPor' => ['label' => 'Criado por', 'sql' => 'criador.idUsuario', 'value' => 'criadoPor', 'format' => 'id-name', 'idValue' => 'criadoPorId'],
        'atualizadoEm' => ['label' => 'Última alteração', 'sql' => 'c.atualizadoEm', 'value' => 'atualizadoEm', 'format' => 'datetime'],
        'alteradoPor' => ['label' => 'Alterado por', 'sql' => 'alterador.idUsuario', 'value' => 'alteradoPor', 'format' => 'id-name', 'idValue' => 'alteradoPorId'],
    ],
];
require __DIR__ . '/../../../components/gestao-acolhidos/relatorio-engine.php';

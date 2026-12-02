<?php
require_once __DIR__ . '/../../../auth/access.php';
$usuarioAtual = appRequirePage('estoque.relatorios/locais-estoque');
$reportConfig = [
    'module' => 'estoque',
    'navbar' => __DIR__ . '/../../../components/estoque/navbar-estoque.php',
    'sidebar' => __DIR__ . '/../../../components/estoque/sidebar-estoque.php',
    'file' => 'locais-estoque.php',
    'title' => 'Relatório de Locais de Armazenagem',
    'pageTitle' => 'Locais de Armazenagem',
    'singular' => 'local',
    'plural' => 'locais',
    'downloadName' => 'relatorio-locais-armazenagem.pdf',
    'select' => 'SELECT l.idLocalEstoque, l.nomeLocal, l.tipoLocal, l.descricaoLocal, l.ativo,
                        l.criadoEm, l.atualizadoEm,
                        (SELECT COUNT(*) FROM tbItemEstoque i WHERE i.idLocalPadrao = l.idLocalEstoque AND i.ativo = 1) AS totalItens,
                        criador.idUsuario AS criadoPorId, criador.nomeCompleto AS criadoPor,
                        alterador.idUsuario AS alteradoPorId, alterador.nomeCompleto AS alteradoPor',
    'from' => 'FROM tbLocalEstoque l
               INNER JOIN tbUsuario criador ON criador.idUsuario = l.idUsuarioCriacao
               LEFT JOIN tbUsuario alterador ON alterador.idUsuario = l.idUsuarioAlteracao',
    'filters' => [
        'nomeLocal' => ['label' => 'Nome do local', 'type' => 'text', 'sql' => 'l.nomeLocal'],
        'tipoLocal' => ['label' => 'Tipo de ambiente', 'type' => 'option', 'sql' => 'l.tipoLocal', 'options' => [
            'Despensa / Cozinha' => 'Despensa / Cozinha',
            'Farmácia / Enfermaria' => 'Farmácia / Enfermaria',
            'Almoxarifado Geral' => 'Almoxarifado Geral',
            'Higiene / Limpeza' => 'Higiene / Limpeza',
            'Rouparia / Enxoval' => 'Rouparia / Enxoval',
            'Geladeira / Câmara Fria' => 'Geladeira / Câmara Fria',
            'Outro' => 'Outro',
        ]],
        'descricaoLocal' => ['label' => 'Descrição', 'type' => 'text', 'sql' => 'l.descricaoLocal'],
        'status' => ['label' => 'Status', 'type' => 'option', 'sql' => 'l.ativo', 'options' => [
            '1' => 'Ativo',
            '0' => 'Inativo',
        ]],
        'criadoEm' => ['label' => 'Data do cadastro', 'type' => 'date', 'sql' => 'DATE(l.criadoEm)'],
    ],
    'columns' => [
        'id' => ['label' => 'ID', 'sql' => 'l.idLocalEstoque', 'value' => 'idLocalEstoque'],
        'nomeLocal' => ['label' => 'Local', 'sql' => 'l.nomeLocal', 'value' => 'nomeLocal'],
        'tipoLocal' => ['label' => 'Tipo de ambiente', 'sql' => 'l.tipoLocal', 'value' => 'tipoLocal'],
        'descricaoLocal' => ['label' => 'Descrição', 'sql' => 'l.descricaoLocal', 'value' => 'descricaoLocal'],
        'totalItens' => ['label' => 'Itens vinculados', 'sql' => 'totalItens', 'value' => 'totalItens'],
        'status' => ['label' => 'Status', 'sql' => 'l.ativo', 'value' => 'ativo', 'format' => 'status'],
        'criadoEm' => ['label' => 'Data do cadastro', 'sql' => 'l.criadoEm', 'value' => 'criadoEm', 'format' => 'datetime'],
        'criadoPor' => ['label' => 'Criado por', 'sql' => 'criador.idUsuario', 'value' => 'criadoPor', 'format' => 'id-name', 'idValue' => 'criadoPorId'],
        'atualizadoEm' => ['label' => 'Última alteração', 'sql' => 'l.atualizadoEm', 'value' => 'atualizadoEm', 'format' => 'datetime'],
        'alteradoPor' => ['label' => 'Alterado por', 'sql' => 'alterador.idUsuario', 'value' => 'alteradoPor', 'format' => 'id-name', 'idValue' => 'alteradoPorId'],
    ],
];
require __DIR__ . '/../../../components/gestao-acolhidos/relatorio-engine.php';

<?php
require_once __DIR__ . '/../../../auth/access.php';
$usuarioAtual = appRequirePage('gestao-acolhidos.relatorios/controle-visitas');
$reportConfig = [
    'file' => 'controle-visitas.php',
    'title' => 'Relatório de Controle de Visitas',
    'pageTitle' => 'Relatório de Controle de Visitas',
    'singular' => 'visita',
    'plural' => 'visitas',
    'downloadName' => 'relatorio-de-visitas.pdf',
    'select' => 'SELECT v.idVisita, v.idAcolhimento, pessoa.nomeCompleto,
                        v.nomeVisitante, v.documentoVisitante, v.parentescoVinculo,
                        v.telefoneVisitante, v.dataHoraEntrada, v.dataHoraSaida,
                        v.situacaoVisita, v.observacoes, v.criadoEm, v.atualizadoEm,
                        criador.idUsuario AS criadoPorId, criador.nomeCompleto AS criadoPor,
                        alterador.idUsuario AS alteradoPorId, alterador.nomeCompleto AS alteradoPor',
    'from' => 'FROM tbVisitaAcolhido v
               INNER JOIN tbAcolhido pessoa ON pessoa.idAcolhido = v.idAcolhido
               INNER JOIN tbUsuario criador ON criador.idUsuario = v.idUsuarioCriacao
               LEFT JOIN tbUsuario alterador ON alterador.idUsuario = v.idUsuarioAlteracao',
    'filters' => [
        'acolhido' => ['label' => 'Nome do acolhido', 'type' => 'text', 'sql' => 'pessoa.nomeCompleto'],
        'visitante' => ['label' => 'Nome do visitante', 'type' => 'text', 'sql' => 'v.nomeVisitante'],
        'vinculo' => ['label' => 'Parentesco / vínculo', 'type' => 'text', 'sql' => 'v.parentescoVinculo'],
        'entrada' => ['label' => 'Período da visita', 'type' => 'date', 'sql' => 'v.dataHoraEntrada'],
        'situacao' => ['label' => 'Situação', 'type' => 'option', 'sql' => 'v.situacaoVisita', 'options' => [
            'Em andamento' => 'Em andamento',
            'Encerrada' => 'Encerrada',
            'Bloqueada / Recusada' => 'Bloqueada / Recusada',
        ]],
    ],
    'columns' => [
        'id' => ['label' => 'ID da visita', 'sql' => 'v.idVisita', 'value' => 'idVisita'],
        'acolhimento' => ['label' => 'ID do acolhimento', 'sql' => 'v.idAcolhimento', 'value' => 'idAcolhimento'],
        'acolhido' => ['label' => 'Acolhido', 'sql' => 'pessoa.nomeCompleto', 'value' => 'nomeCompleto'],
        'visitante' => ['label' => 'Visitante', 'sql' => 'v.nomeVisitante', 'value' => 'nomeVisitante'],
        'documento' => ['label' => 'Documento', 'sql' => 'v.documentoVisitante', 'value' => 'documentoVisitante'],
        'vinculo' => ['label' => 'Parentesco / vínculo', 'sql' => 'v.parentescoVinculo', 'value' => 'parentescoVinculo'],
        'telefone' => ['label' => 'Telefone', 'sql' => 'v.telefoneVisitante', 'value' => 'telefoneVisitante'],
        'entrada' => ['label' => 'Entrada', 'sql' => 'v.dataHoraEntrada', 'value' => 'dataHoraEntrada', 'format' => 'datetime'],
        'saida' => ['label' => 'Saída', 'sql' => 'v.dataHoraSaida', 'value' => 'dataHoraSaida', 'format' => 'datetime'],
        'situacao' => ['label' => 'Situação', 'sql' => 'v.situacaoVisita', 'value' => 'situacaoVisita'],
        'observacoes' => ['label' => 'Observações', 'sql' => 'v.observacoes', 'value' => 'observacoes'],
        'criadoEm' => ['label' => 'Criado em', 'sql' => 'v.criadoEm', 'value' => 'criadoEm', 'format' => 'datetime'],
        'criadoPor' => ['label' => 'Criado por', 'sql' => 'criador.idUsuario', 'value' => 'criadoPor', 'format' => 'id-name', 'idValue' => 'criadoPorId'],
        'atualizadoEm' => ['label' => 'Última alteração', 'sql' => 'v.atualizadoEm', 'value' => 'atualizadoEm', 'format' => 'datetime'],
        'alteradoPor' => ['label' => 'Alterado por', 'sql' => 'alterador.idUsuario', 'value' => 'alteradoPor', 'format' => 'id-name', 'idValue' => 'alteradoPorId'],
    ],
];
require __DIR__ . '/../../../components/gestao-acolhidos/relatorio-engine.php';

<?php
require_once __DIR__ . '/../../../auth/access.php';
$usuarioAtual = appRequirePage('gestao-acolhidos.relatorios/saidas-temporarias');
$reportConfig = [
    'file' => 'saidas-temporarias.php',
    'title' => 'Relatório de Saídas Temporárias',
    'pageTitle' => 'Relatório de Saídas Temporárias',
    'singular' => 'saída temporária',
    'plural' => 'saídas temporárias',
    'downloadName' => 'relatorio-de-saidas-temporarias.pdf',
    'select' => 'SELECT s.idSaidaTemporaria, s.idAcolhimento, pessoa.nomeCompleto,
                        s.motivoSaida, s.destino, s.acompanhanteResponsavel, s.telefoneContato,
                        s.dataHoraSaida, s.previsaoRetorno, s.dataHoraRetorno, s.statusSaida,
                        s.observacoes, s.criadoEm, s.atualizadoEm,
                        criador.idUsuario AS criadoPorId, criador.nomeCompleto AS criadoPor,
                        alterador.idUsuario AS alteradoPorId, alterador.nomeCompleto AS alteradoPor',
    'from' => 'FROM tbSaidaTemporaria s
               INNER JOIN tbAcolhido pessoa ON pessoa.idAcolhido = s.idAcolhido
               INNER JOIN tbUsuario criador ON criador.idUsuario = s.idUsuarioCriacao
               LEFT JOIN tbUsuario alterador ON alterador.idUsuario = s.idUsuarioAlteracao',
    'filters' => [
        'acolhido' => ['label' => 'Nome do acolhido', 'type' => 'text', 'sql' => 'pessoa.nomeCompleto'],
        'destino' => ['label' => 'Destino', 'type' => 'text', 'sql' => 's.destino'],
        'acompanhante' => ['label' => 'Acompanhante / responsável', 'type' => 'text', 'sql' => 's.acompanhanteResponsavel'],
        'saida' => ['label' => 'Período de saída', 'type' => 'date', 'sql' => 's.dataHoraSaida'],
        'motivo' => ['label' => 'Motivo', 'type' => 'option', 'sql' => 's.motivoSaida', 'options' => [
            'Escola / Curso' => 'Escola / Curso',
            'Trabalho' => 'Trabalho',
            'Consulta / Exame Médico' => 'Consulta / Exame Médico',
            'Audiência / Compromisso Legal' => 'Audiência / Compromisso Legal',
            'Passeio / Visita Familiar' => 'Passeio / Visita Familiar',
            'Atividade Externa' => 'Atividade Externa',
            'Evasão / Fuga' => 'Evasão / Fuga',
            'Outro' => 'Outro',
        ]],
        'status' => ['label' => 'Situação', 'type' => 'option', 'sql' => 's.statusSaida', 'options' => [
            'Fora da casa' => 'Fora da casa',
            'Retornou' => 'Retornou',
            'Evasão' => 'Evasão',
            'Cancelada' => 'Cancelada',
        ]],
    ],
    'columns' => [
        'id' => ['label' => 'ID da saída', 'sql' => 's.idSaidaTemporaria', 'value' => 'idSaidaTemporaria'],
        'acolhimento' => ['label' => 'ID do acolhimento', 'sql' => 's.idAcolhimento', 'value' => 'idAcolhimento'],
        'acolhido' => ['label' => 'Acolhido', 'sql' => 'pessoa.nomeCompleto', 'value' => 'nomeCompleto'],
        'motivo' => ['label' => 'Motivo', 'sql' => 's.motivoSaida', 'value' => 'motivoSaida'],
        'destino' => ['label' => 'Destino', 'sql' => 's.destino', 'value' => 'destino'],
        'acompanhante' => ['label' => 'Acompanhante / responsável', 'sql' => 's.acompanhanteResponsavel', 'value' => 'acompanhanteResponsavel'],
        'telefone' => ['label' => 'Telefone', 'sql' => 's.telefoneContato', 'value' => 'telefoneContato'],
        'saida' => ['label' => 'Saída', 'sql' => 's.dataHoraSaida', 'value' => 'dataHoraSaida', 'format' => 'datetime'],
        'previsao' => ['label' => 'Previsão de retorno', 'sql' => 's.previsaoRetorno', 'value' => 'previsaoRetorno', 'format' => 'datetime'],
        'retorno' => ['label' => 'Retorno efetivo', 'sql' => 's.dataHoraRetorno', 'value' => 'dataHoraRetorno', 'format' => 'datetime'],
        'status' => ['label' => 'Situação', 'sql' => 's.statusSaida', 'value' => 'statusSaida'],
        'observacoes' => ['label' => 'Observações', 'sql' => 's.observacoes', 'value' => 'observacoes'],
        'criadoEm' => ['label' => 'Criado em', 'sql' => 's.criadoEm', 'value' => 'criadoEm', 'format' => 'datetime'],
        'criadoPor' => ['label' => 'Criado por', 'sql' => 'criador.idUsuario', 'value' => 'criadoPor', 'format' => 'id-name', 'idValue' => 'criadoPorId'],
        'atualizadoEm' => ['label' => 'Última alteração', 'sql' => 's.atualizadoEm', 'value' => 'atualizadoEm', 'format' => 'datetime'],
        'alteradoPor' => ['label' => 'Alterado por', 'sql' => 'alterador.idUsuario', 'value' => 'alteradoPor', 'format' => 'id-name', 'idValue' => 'alteradoPorId'],
    ],
];
require __DIR__ . '/../../../components/gestao-acolhidos/relatorio-engine.php';

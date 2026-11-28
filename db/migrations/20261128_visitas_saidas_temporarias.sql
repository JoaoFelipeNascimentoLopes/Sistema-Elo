-- Tabelas de Controle de Visitas (autorizações/restrições + registros) e Saídas Temporárias

CREATE TABLE IF NOT EXISTS tbVisitanteAutorizacao (
    idAutorizacao INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idAcolhido INT UNSIGNED NOT NULL,
    nomeVisitante VARCHAR(150) NOT NULL,
    documento VARCHAR(30) NULL,
    parentescoVinculo VARCHAR(80) NOT NULL,
    telefone VARCHAR(30) NULL,
    tipoPermissao ENUM('Autorizado', 'Restrito / Proibido') NOT NULL DEFAULT 'Autorizado',
    motivoObservacao VARCHAR(500) NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idAutorizacao),
    KEY idx_tbVisitanteAutorizacao_acolhido_tipo (idAcolhido, tipoPermissao, ativo),
    KEY idx_tbVisitanteAutorizacao_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbVisitanteAutorizacao_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbVisitanteAutorizacao_acolhido
        FOREIGN KEY (idAcolhido) REFERENCES tbAcolhido (idAcolhido)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbVisitanteAutorizacao_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbVisitanteAutorizacao_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbVisitaAcolhido (
    idVisita INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idAcolhimento INT UNSIGNED NOT NULL,
    idAcolhido INT UNSIGNED NOT NULL,
    nomeVisitante VARCHAR(150) NOT NULL,
    documentoVisitante VARCHAR(30) NULL,
    parentescoVinculo VARCHAR(80) NOT NULL,
    telefoneVisitante VARCHAR(30) NULL,
    dataHoraEntrada DATETIME NOT NULL,
    dataHoraSaida DATETIME NULL,
    situacaoVisita ENUM('Em andamento', 'Encerrada', 'Bloqueada / Recusada') NOT NULL DEFAULT 'Em andamento',
    observacoes VARCHAR(500) NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idVisita),
    KEY idx_tbVisitaAcolhido_entrada_situacao (dataHoraEntrada, situacaoVisita),
    KEY idx_tbVisitaAcolhido_acolhido (idAcolhido, dataHoraEntrada),
    KEY idx_tbVisitaAcolhido_acolhimento (idAcolhimento),
    KEY idx_tbVisitaAcolhido_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbVisitaAcolhido_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbVisitaAcolhido_acolhimento
        FOREIGN KEY (idAcolhimento) REFERENCES tbAcolhimento (idAcolhimento)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbVisitaAcolhido_acolhido
        FOREIGN KEY (idAcolhido) REFERENCES tbAcolhido (idAcolhido)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbVisitaAcolhido_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbVisitaAcolhido_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbSaidaTemporaria (
    idSaidaTemporaria INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idAcolhimento INT UNSIGNED NOT NULL,
    idAcolhido INT UNSIGNED NOT NULL,
    motivoSaida ENUM(
        'Escola / Curso',
        'Trabalho',
        'Consulta / Exame Médico',
        'Audiência / Compromisso Legal',
        'Passeio / Visita Familiar',
        'Atividade Externa',
        'Evasão / Fuga',
        'Outro'
    ) NOT NULL DEFAULT 'Atividade Externa',
    destino VARCHAR(200) NOT NULL,
    acompanhanteResponsavel VARCHAR(150) NULL,
    telefoneContato VARCHAR(30) NULL,
    dataHoraSaida DATETIME NOT NULL,
    previsaoRetorno DATETIME NULL,
    dataHoraRetorno DATETIME NULL,
    statusSaida ENUM('Fora da casa', 'Retornou', 'Evasão', 'Cancelada') NOT NULL DEFAULT 'Fora da casa',
    observacoes VARCHAR(500) NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idSaidaTemporaria),
    KEY idx_tbSaidaTemporaria_status_saida (statusSaida, dataHoraSaida),
    KEY idx_tbSaidaTemporaria_acolhido (idAcolhido, dataHoraSaida),
    KEY idx_tbSaidaTemporaria_acolhimento (idAcolhimento),
    KEY idx_tbSaidaTemporaria_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbSaidaTemporaria_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbSaidaTemporaria_acolhimento
        FOREIGN KEY (idAcolhimento) REFERENCES tbAcolhimento (idAcolhimento)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbSaidaTemporaria_acolhido
        FOREIGN KEY (idAcolhido) REFERENCES tbAcolhido (idAcolhido)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbSaidaTemporaria_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbSaidaTemporaria_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

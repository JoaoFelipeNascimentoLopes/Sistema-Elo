-- Tabela de documentos pessoais anexados ao prontuário de cada acolhido
CREATE TABLE IF NOT EXISTS tbDocumentoAcolhido (
    idDocumentoAcolhido INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idAcolhido INT UNSIGNED NOT NULL,
    tipoDocumento ENUM(
        'RG / Identidade',
        'CPF',
        'Certidão de Nascimento',
        'Cartão SUS',
        'Guia de Acolhimento',
        'Ofício / Decisão Judicial',
        'Laudo / Receita Médica',
        'Histórico Escolar',
        'Outros'
    ) NOT NULL DEFAULT 'Outros',
    titulo VARCHAR(150) NOT NULL,
    numeroDocumento VARCHAR(80) NULL,
    dataDocumento DATE NULL,
    caminhoArquivo VARCHAR(255) NOT NULL,
    nomeOriginalArquivo VARCHAR(255) NOT NULL,
    observacoes VARCHAR(500) NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (idDocumentoAcolhido),
    KEY idx_tbDocumentoAcolhido_acolhido_data (idAcolhido, criadoEm),
    KEY idx_tbDocumentoAcolhido_tipo (tipoDocumento),
    KEY idx_tbDocumentoAcolhido_idUsuarioCriacao (idUsuarioCriacao),
    CONSTRAINT fk_tbDocumentoAcolhido_acolhido
        FOREIGN KEY (idAcolhido) REFERENCES tbAcolhido (idAcolhido)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbDocumentoAcolhido_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

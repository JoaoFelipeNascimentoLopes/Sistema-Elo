-- Tabela de Categorias de Estoque (Módulo Estoque)

CREATE TABLE IF NOT EXISTS tbCategoriaEstoque (
    idCategoriaEstoque INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nomeCategoria VARCHAR(120) NOT NULL,
    descricaoCategoria VARCHAR(500) NULL,
    controlaValidade TINYINT(1) NOT NULL DEFAULT 0,
    itemControlado TINYINT(1) NOT NULL DEFAULT 0,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idCategoriaEstoque),
    UNIQUE KEY uk_tbCategoriaEstoque_nome (nomeCategoria),
    KEY idx_tbCategoriaEstoque_ativo (ativo),
    KEY idx_tbCategoriaEstoque_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbCategoriaEstoque_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbCategoriaEstoque_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbCategoriaEstoque_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

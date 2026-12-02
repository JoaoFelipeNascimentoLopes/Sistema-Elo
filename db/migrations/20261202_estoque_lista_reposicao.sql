-- Módulo Estoque — Persistência e Histórico de Listas de Reposição (Compras e Campanhas de Doação)

CREATE TABLE IF NOT EXISTS tbListaReposicao (
    idListaReposicao INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tituloLista VARCHAR(150) NOT NULL,
    modalidade ENUM('Pedido de Compra', 'Campanha de Doação', 'Compra e Doação') NOT NULL DEFAULT 'Pedido de Compra',
    statusLista ENUM('Aberta', 'Em andamento', 'Atendida', 'Cancelada') NOT NULL DEFAULT 'Aberta',
    dataSolicitacao DATETIME NOT NULL,
    observacoes VARCHAR(500) NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idListaReposicao),
    KEY idx_tbListaReposicao_status_data (statusLista, dataSolicitacao),
    KEY idx_tbListaReposicao_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbListaReposicao_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbListaReposicao_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbListaReposicao_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbListaReposicaoItem (
    idListaReposicaoItem INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idListaReposicao INT UNSIGNED NOT NULL,
    idItemEstoque INT UNSIGNED NOT NULL,
    saldoNoMomento DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    minimoNoMomento DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    quantidadeSolicitada DECIMAL(12,3) NOT NULL,
    unidadeSolicitada VARCHAR(30) NOT NULL,
    prioridade ENUM('Urgente', 'Normal') NOT NULL DEFAULT 'Normal',
    PRIMARY KEY (idListaReposicaoItem),
    KEY idx_tbListaReposicaoItem_lista (idListaReposicao),
    KEY idx_tbListaReposicaoItem_item (idItemEstoque),
    CONSTRAINT fk_tbListaReposicaoItem_lista
        FOREIGN KEY (idListaReposicao) REFERENCES tbListaReposicao (idListaReposicao)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_tbListaReposicaoItem_item
        FOREIGN KEY (idItemEstoque) REFERENCES tbItemEstoque (idItemEstoque)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

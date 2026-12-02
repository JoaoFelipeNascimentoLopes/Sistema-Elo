-- Módulo Estoque — Movimentações (Entradas, Saídas, Lotes/Validade FEFO e Inventário/Balanço Físico)

CREATE TABLE IF NOT EXISTS tbLoteEstoque (
    idLoteEstoque INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idItemEstoque INT UNSIGNED NOT NULL,
    idLocalEstoque INT UNSIGNED NULL,
    numeroLote VARCHAR(60) NOT NULL,
    dataFabricacao DATE NULL,
    dataValidade DATE NULL,
    quantidadeAtual DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    observacoes VARCHAR(255) NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idLoteEstoque),
    KEY idx_tbLoteEstoque_fefo (idItemEstoque, quantidadeAtual, dataValidade),
    KEY idx_tbLoteEstoque_item_lote (idItemEstoque, numeroLote, dataValidade),
    KEY idx_tbLoteEstoque_validade (dataValidade, quantidadeAtual),
    KEY idx_tbLoteEstoque_local (idLocalEstoque),
    KEY idx_tbLoteEstoque_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbLoteEstoque_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbLoteEstoque_item
        FOREIGN KEY (idItemEstoque) REFERENCES tbItemEstoque (idItemEstoque)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbLoteEstoque_local
        FOREIGN KEY (idLocalEstoque) REFERENCES tbLocalEstoque (idLocalEstoque)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbLoteEstoque_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbLoteEstoque_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbMovimentacaoEstoque (
    idMovimentacaoEstoque INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tipoMovimentacao ENUM('Entrada', 'Saída', 'Ajuste') NOT NULL,
    subtipoMovimentacao ENUM(
        'Doação',
        'Compra',
        'Devolução',
        'Transferência',
        'Consumo Interno',
        'Dispensação / Acolhido',
        'Perda / Avaria',
        'Vencimento / Descarte',
        'Inventário / Balanço',
        'Outro'
    ) NOT NULL,
    dataMovimentacao DATETIME NOT NULL,
    numeroDocumento VARCHAR(60) NULL,
    origemDestino VARCHAR(160) NULL,
    idFornecedorPrestador INT UNSIGNED NULL,
    idDoadorContribuinte INT UNSIGNED NULL,
    idAcolhido INT UNSIGNED NULL,
    idColaboradorResponsavel INT UNSIGNED NULL,
    idLocalEstoque INT UNSIGNED NULL,
    observacoes VARCHAR(500) NULL,
    statusMovimentacao ENUM('Concluída', 'Cancelada') NOT NULL DEFAULT 'Concluída',
    motivoCancelamento VARCHAR(255) NULL,
    canceladoPor INT UNSIGNED NULL,
    canceladoEm DATETIME NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idMovimentacaoEstoque),
    KEY idx_tbMovimentacaoEstoque_tipo_data (tipoMovimentacao, dataMovimentacao),
    KEY idx_tbMovimentacaoEstoque_status (statusMovimentacao, dataMovimentacao),
    KEY idx_tbMovimentacaoEstoque_fornecedor (idFornecedorPrestador),
    KEY idx_tbMovimentacaoEstoque_doador (idDoadorContribuinte),
    KEY idx_tbMovimentacaoEstoque_acolhido (idAcolhido),
    KEY idx_tbMovimentacaoEstoque_colaborador (idColaboradorResponsavel),
    KEY idx_tbMovimentacaoEstoque_local (idLocalEstoque),
    KEY idx_tbMovimentacaoEstoque_canceladoPor (canceladoPor),
    KEY idx_tbMovimentacaoEstoque_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbMovimentacaoEstoque_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbMovimentacaoEstoque_fornecedor
        FOREIGN KEY (idFornecedorPrestador) REFERENCES tbFornecedorPrestador (idFornecedorPrestador)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbMovimentacaoEstoque_doador
        FOREIGN KEY (idDoadorContribuinte) REFERENCES tbDoadorContribuinte (idDoadorContribuinte)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbMovimentacaoEstoque_acolhido
        FOREIGN KEY (idAcolhido) REFERENCES tbAcolhido (idAcolhido)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbMovimentacaoEstoque_colaborador
        FOREIGN KEY (idColaboradorResponsavel) REFERENCES tbColaborador (idColaborador)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbMovimentacaoEstoque_local
        FOREIGN KEY (idLocalEstoque) REFERENCES tbLocalEstoque (idLocalEstoque)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbMovimentacaoEstoque_canceladoPor
        FOREIGN KEY (canceladoPor) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbMovimentacaoEstoque_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbMovimentacaoEstoque_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbMovimentacaoEstoqueItem (
    idMovimentacaoItem INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idMovimentacaoEstoque INT UNSIGNED NOT NULL,
    idItemEstoque INT UNSIGNED NOT NULL,
    idLoteEstoque INT UNSIGNED NULL,
    unidadeInformada VARCHAR(30) NOT NULL,
    fatorAplicado DECIMAL(12,3) NOT NULL DEFAULT 1.000,
    quantidadeInformada DECIMAL(12,3) NOT NULL,
    quantidadeBase DECIMAL(12,3) NOT NULL,
    direcaoAjuste ENUM('Entrada', 'Saída') NOT NULL DEFAULT 'Entrada',
    valorUnitario DECIMAL(12,2) NULL,
    saldoAnterior DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    saldoPosterior DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    observacaoItem VARCHAR(255) NULL,
    PRIMARY KEY (idMovimentacaoItem),
    KEY idx_tbMovimentacaoEstoqueItem_mov (idMovimentacaoEstoque),
    KEY idx_tbMovimentacaoEstoqueItem_item (idItemEstoque),
    KEY idx_tbMovimentacaoEstoqueItem_lote (idLoteEstoque),
    CONSTRAINT fk_tbMovimentacaoEstoqueItem_mov
        FOREIGN KEY (idMovimentacaoEstoque) REFERENCES tbMovimentacaoEstoque (idMovimentacaoEstoque)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_tbMovimentacaoEstoqueItem_item
        FOREIGN KEY (idItemEstoque) REFERENCES tbItemEstoque (idItemEstoque)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbMovimentacaoEstoqueItem_lote
        FOREIGN KEY (idLoteEstoque) REFERENCES tbLoteEstoque (idLoteEstoque)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbInventarioEstoque (
    idInventarioEstoque INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tituloInventario VARCHAR(150) NOT NULL,
    idLocalEstoque INT UNSIGNED NULL,
    idCategoriaEstoque INT UNSIGNED NULL,
    dataInventario DATETIME NOT NULL,
    totalItensContados INT UNSIGNED NOT NULL DEFAULT 0,
    totalDivergencias INT UNSIGNED NOT NULL DEFAULT 0,
    idMovimentacaoAjuste INT UNSIGNED NULL,
    observacoes VARCHAR(500) NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idInventarioEstoque),
    KEY idx_tbInventarioEstoque_data (dataInventario),
    KEY idx_tbInventarioEstoque_local (idLocalEstoque),
    KEY idx_tbInventarioEstoque_categoria (idCategoriaEstoque),
    KEY idx_tbInventarioEstoque_movAjuste (idMovimentacaoAjuste),
    KEY idx_tbInventarioEstoque_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbInventarioEstoque_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbInventarioEstoque_local
        FOREIGN KEY (idLocalEstoque) REFERENCES tbLocalEstoque (idLocalEstoque)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbInventarioEstoque_categoria
        FOREIGN KEY (idCategoriaEstoque) REFERENCES tbCategoriaEstoque (idCategoriaEstoque)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbInventarioEstoque_movAjuste
        FOREIGN KEY (idMovimentacaoAjuste) REFERENCES tbMovimentacaoEstoque (idMovimentacaoEstoque)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbInventarioEstoque_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbInventarioEstoque_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbInventarioEstoqueItem (
    idInventarioItem INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idInventarioEstoque INT UNSIGNED NOT NULL,
    idItemEstoque INT UNSIGNED NOT NULL,
    saldoSistema DECIMAL(12,3) NOT NULL,
    saldoContado DECIMAL(12,3) NOT NULL,
    diferenca DECIMAL(12,3) NOT NULL,
    observacaoItem VARCHAR(255) NULL,
    PRIMARY KEY (idInventarioItem),
    KEY idx_tbInventarioEstoqueItem_inv (idInventarioEstoque),
    KEY idx_tbInventarioEstoqueItem_item (idItemEstoque),
    CONSTRAINT fk_tbInventarioEstoqueItem_inv
        FOREIGN KEY (idInventarioEstoque) REFERENCES tbInventarioEstoque (idInventarioEstoque)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_tbInventarioEstoqueItem_item
        FOREIGN KEY (idItemEstoque) REFERENCES tbItemEstoque (idItemEstoque)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

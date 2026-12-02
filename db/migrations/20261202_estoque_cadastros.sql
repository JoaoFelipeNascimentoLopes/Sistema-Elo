-- Evolução de Categorias de Estoque (perfil/tipo dinâmico) + Locais de Armazenagem + Itens / Suprimentos

ALTER TABLE tbCategoriaEstoque
    ADD COLUMN tipoCategoria ENUM(
        'Insumo Geral',
        'Medicamento',
        'Alimento',
        'Higiene / Limpeza',
        'Vestuário / Enxoval',
        'Material de Enfermagem'
    ) NOT NULL DEFAULT 'Insumo Geral' AFTER descricaoCategoria;

CREATE TABLE IF NOT EXISTS tbLocalEstoque (
    idLocalEstoque INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nomeLocal VARCHAR(120) NOT NULL,
    tipoLocal ENUM(
        'Despensa / Cozinha',
        'Farmácia / Enfermaria',
        'Almoxarifado Geral',
        'Higiene / Limpeza',
        'Rouparia / Enxoval',
        'Geladeira / Câmara Fria',
        'Outro'
    ) NOT NULL DEFAULT 'Almoxarifado Geral',
    descricaoLocal VARCHAR(500) NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idLocalEstoque),
    UNIQUE KEY uk_tbLocalEstoque_nome (nomeLocal),
    KEY idx_tbLocalEstoque_ativo (ativo),
    KEY idx_tbLocalEstoque_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbLocalEstoque_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbLocalEstoque_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbLocalEstoque_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbItemEstoque (
    idItemEstoque INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idCategoriaEstoque INT UNSIGNED NOT NULL,
    idLocalPadrao INT UNSIGNED NULL,
    codigoBarras VARCHAR(60) NULL,
    nomeItem VARCHAR(160) NOT NULL,
    marcaLaboratorio VARCHAR(120) NULL,
    descricaoPrincipioAtivo VARCHAR(500) NULL,
    unidadeMedida VARCHAR(30) NOT NULL DEFAULT 'un',
    quantidadeMinima DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    quantidadeAtual DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    controlaValidade TINYINT(1) NOT NULL DEFAULT 0,
    itemControlado TINYINT(1) NOT NULL DEFAULT 0,
    dosagemConcentracao VARCHAR(80) NULL,
    formaFarmaceutica VARCHAR(60) NULL,
    viaAdministracao VARCHAR(60) NULL,
    exigeReceita ENUM('Não exige', 'Receita Simples', 'Receita Especial / Controlado') NOT NULL DEFAULT 'Não exige',
    conservacao VARCHAR(80) NULL,
    tamanhoEspecificacao VARCHAR(80) NULL,
    observacoes VARCHAR(500) NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idItemEstoque),
    UNIQUE KEY uk_tbItemEstoque_codigoBarras (codigoBarras),
    KEY idx_tbItemEstoque_categoria (idCategoriaEstoque, ativo),
    KEY idx_tbItemEstoque_local (idLocalPadrao),
    KEY idx_tbItemEstoque_nome (nomeItem),
    KEY idx_tbItemEstoque_estoque_minimo (ativo, quantidadeAtual, quantidadeMinima),
    KEY idx_tbItemEstoque_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbItemEstoque_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbItemEstoque_categoria
        FOREIGN KEY (idCategoriaEstoque) REFERENCES tbCategoriaEstoque (idCategoriaEstoque)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbItemEstoque_localPadrao
        FOREIGN KEY (idLocalPadrao) REFERENCES tbLocalEstoque (idLocalEstoque)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbItemEstoque_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbItemEstoque_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

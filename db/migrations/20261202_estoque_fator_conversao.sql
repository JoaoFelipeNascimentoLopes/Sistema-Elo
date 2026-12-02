-- Adiciona unidade de embalagem de entrada e fator de conversão em tbItemEstoque
-- Permite lançar entradas em embalagens fechadas (ex.: Caixa, Pacote, Fardo)
-- enquanto mantém o saldo e as saídas/medicações na menor unidade de consumo (ex.: Comprimido, Unidade).

ALTER TABLE tbItemEstoque
    ADD COLUMN unidadeEmbalagem VARCHAR(30) NULL AFTER unidadeMedida,
    ADD COLUMN fatorConversao DECIMAL(12,3) NOT NULL DEFAULT 1.000 AFTER unidadeEmbalagem;

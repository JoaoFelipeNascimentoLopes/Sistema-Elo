-- Adiciona inventário de pertences levados no desligamento/saída do acolhido
ALTER TABLE tbAcolhimento
    ADD COLUMN IF NOT EXISTS inventarioSaida TEXT NULL AFTER inventarioPertences;

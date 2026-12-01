<?php
/**
 * Configuração de módulos habilitados para esta instância/cliente do Sistema Elo.
 *
 * Como usar em produção (por cliente):
 *   1. Copie este arquivo para `config/modulos.php` no servidor do cliente.
 *   2. Edite o array abaixo listando apenas os módulos ativos para aquele cliente.
 *   3. O arquivo `config/modulos.php` está no `.gitignore`, portanto nunca será
 *      sobrescrito ao atualizar o código do sistema.
 *
 * Regras:
 *   - Se `config/modulos.php` NÃO existir (ex.: ambiente de desenvolvimento local),
 *     todos os módulos presentes em `pages/` ficam habilitados automaticamente.
 *   - Use `['*']` para liberar automaticamente todos os módulos (ex.: instituição
 *     parceira / plano fundador).
 *   - O módulo `'geral'` é sempre obrigatório (mesmo se omitido da lista).
 */

return [
    'geral',
    'gestao-acolhidos',
    'financeiro',
    // 'atendimento',
    // 'estoque',
];

# Changelog

Formato baseado em [Keep a Changelog](https://keepachangelog.com/pt-BR/1.0.0/).
Versionamento semântico: `MAJOR.MINOR.PATCH`.

## [1.3.5] — 2026-12-15

### Corrigido
- **Vendas por Marketplace**: resumo passa a trazer **Empresa unificada** (agrupa por empresa)

## [1.3.4] — 2026-12-15

### Adicionado
- Relatório **Vendas por Canal** (resumo + analítico)
- Relatório **Vendas por Marketplace** (resumo + analítico; sem marketplace = *Venda loja física*)

## [1.3.3] — 2026-12-14

### Adicionado
- Botão **IA** em todos os relatórios: abre modal de conversa focada naquele relatório (filtros/aba atuais)
- Modal sticky: só fecha pelo botão **Fechar** (sem fechar no fundo nem no Esc)

## [1.3.2] — 2026-12-14

### Adicionado
- **Consultor IA** (Anthropic Claude): chave API criptografada, chat de consultoria comercial/financeira/administrativa
- Tools somente leitura nos relatórios do Insight (listar/consultar), com gráficos e exportação Excel na conversa

## [1.3.1] — 2026-12-14

### Corrigido
- Seeds do pacote MyCommerce passam a ficar em `app/seeds/` (a pasta `data/` era protegida no update e os arquivos `_seed_*.php` não chegavam no cliente)
- Atualizador copia seeds explicitamente e sincroniza o pacote em todas as conexões

## [1.3.0] — 2026-12-14

### Adicionado
- Relatório **Vendas por Cliente** (resumo + analítico)
- Relatório **Receitas × Despesas** (financeiro) com modais de detalhe
- Relatório **Curva ABC Clientes**
- **Consulta produto** multi-base (preço/estoque e comparação de preço)
- Após atualizar o sistema, o pacote MyCommerce é sincronizado automaticamente nas conexões

### Alterado
- PDF de impressão dos relatórios (cabeçalho, filtros, KPIs e formatação)
- Tela de conexões avisa e destaca quando faltam relatórios do pacote padrão

## [1.2.0] — 2026-12-10

### Adicionado
- Pacote padrão de relatórios **MyCommerce** (instalar/restaurar na conexão)
- Relatório **Eficiência de Estoque** (mix vendido × estoque) por empresa, vendedor, seção, grupo, subgrupo, marca e detalhe
- Faixas de eficiência 0–70% ruim / 70–90% excelente / 90–100% péssimo e flag para incluir negativos só no cálculo
- **Consulta rápida** de produtos e atalho no menu
- PWA / instalação Windows (manifest, service worker, atalhos `.vbs`/`.bat`)
- Importação de imagens Mix → `imgprodutos` e endpoint `produto_imagem.php`
- Busca e imagens no confronto Mix Fiscal (Visão geral / Ajustes)

### Alterado
- Chips e visão do grid: agrupar por vendedor, seção, grupo, subgrupo, marca e faixa
- Conexões com campo de sistema e restauração do pacote de relatórios

## [1.1.2] — 2026-12-08

### Corrigido
- Extração do pacote sem depender só do `ZipArchive` (fallback `tar` / PowerShell no XAMPP)

## [1.1.1] — 2026-12-08

### Corrigido
- Atualizador usa GitHub **público** por padrão (sem token/config)
- Tela de atualização só com **Checar versão** e **Atualizar agora**
- Download via ZIP público da release (`archive/refs/tags/...`)

## [1.1.0] — 2026-12-08

### Adicionado
- Confronto Mix Fiscal na **Visão geral** (Ajustes Fiscais)
- Regime **Lucro Presumido**: campos `Cst_*_LP`, `Aliq_*_LP`, `CodigoCF`, CBS/IBS/IS
- Regime **Simples**: campos `Cst_*_Simples`, CSOSN e IPI
- Colunas Sistema × Mix para reforma, CBS, IBS e IS

### Alterado
- Página Mix Fiscal focada em configuração; confronto na visão geral

## [1.0.0] — 2026-12-08

### Adicionado
- Insight: relatórios multi-banco MyCommerce, empresas unificadas e exportações
- Módulo Ajustes Fiscais / Mix Fiscal (confronto sistema × Mix, CBS/IBS)
- Atualizador automático via GitHub (preserva usuários, conexões e `data/`)
- Arquivo `VERSION` e changelog

[1.3.5]: https://github.com/matheusvisual/insight/releases/tag/v1.3.5
[1.3.4]: https://github.com/matheusvisual/insight/releases/tag/v1.3.4
[1.3.3]: https://github.com/matheusvisual/insight/releases/tag/v1.3.3
[1.3.2]: https://github.com/matheusvisual/insight/releases/tag/v1.3.2
[1.3.1]: https://github.com/matheusvisual/insight/releases/tag/v1.3.1
[1.3.0]: https://github.com/matheusvisual/insight/releases/tag/v1.3.0
[1.2.0]: https://github.com/matheusvisual/insight/releases/tag/v1.2.0
[1.1.2]: https://github.com/matheusvisual/insight/releases/tag/v1.1.2
[1.1.1]: https://github.com/matheusvisual/insight/releases/tag/v1.1.1
[1.1.0]: https://github.com/matheusvisual/insight/releases/tag/v1.1.0
[1.0.0]: https://github.com/matheusvisual/insight/releases/tag/v1.0.0

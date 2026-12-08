# Changelog

Formato baseado em [Keep a Changelog](https://keepachangelog.com/pt-BR/1.0.0/).
Versionamento semântico: `MAJOR.MINOR.PATCH`.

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

[1.1.2]: https://github.com/matheusvisual/insight/releases/tag/v1.1.2
[1.1.1]: https://github.com/matheusvisual/insight/releases/tag/v1.1.1
[1.1.0]: https://github.com/matheusvisual/insight/releases/tag/v1.1.0
[1.0.0]: https://github.com/matheusvisual/insight/releases/tag/v1.0.0

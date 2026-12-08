# Insight

Gestão de indicadores e relatórios multi-banco (MyCommerce) + Ajustes Fiscais / Mix Fiscal.

## Acesso inicial

Na **primeira instalação** (banco local vazio), o sistema cria o administrador padrão:

| Campo | Valor |
|-------|--------|
| E-mail | `teste@teste.com` |
| Senha | `123` |

Altere a senha após o primeiro login. Atualizações **não** recriam nem apagam usuários existentes.

## Requisitos

- PHP 8.2+ (extensões: `pdo_sqlite`, `pdo_mysql`, `openssl`, `curl`, `zip`)
- Apache/XAMPP com `mod_rewrite` opcional

## Instalação

1. Clone ou baixe o repositório para o servidor (ex.: `C:\xampp\htdocs\Reltorios`).
2. Garanta permissão de escrita em `data/`.
3. Abra no navegador e entre com `teste@teste.com` / `123`.
4. Cadastre as **conexões MySQL** dos clientes em Configurações.

Arquivos locais (não versionados):

- `data/app.sqlite` — usuários, conexões, relatórios
- `data/app.key` — criptografia das senhas de conexão
- `data/update.json` — token/repo do atualizador (opcional)

## Versionamento

- Arquivo `VERSION` na raiz (semântico: `MAJOR.MINOR.PATCH`)
- Histórico em `CHANGELOG.md`
- Releases GitHub com tag `vX.Y.Z`

## Atualizar sem perder dados

Em **Configurações → Atualizar** (GitHub público `matheusvisual/insight`, sem token):

1. **Checar versão** — compara a instalação com a última release
2. **Atualizar agora** — backup de `data/app.sqlite` / `data/app.key` e troca só o código

Usuários e conexões dos clientes **não** são alterados.

## Desenvolvimento

```bash
git clone https://github.com/matheusvisual/insight.git
cd insight
# data/app.sqlite e data/app.key são gerados automaticamente
```

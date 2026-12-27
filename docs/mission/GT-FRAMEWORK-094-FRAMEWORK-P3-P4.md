# GT-FRAMEWORK-094: release e publicação do Framework 0.1.0

## Retomada

- Feito e provado: `gouveatech/framework` v0.1.0 no GitHub e no Packagist, tag no commit `213df5ffc1c59cc8cd22a1539f2e3f8b3325800d`, seis provas completas.
- Decisões fechadas: o código da tag é idêntico ao aprovado na P2 (`210355f`); a regressão do pacote publicado fica fora da tag.
- Bloqueio atual: nenhum.
- Próximo passo: o Skeleton pode exigir `gouveatech/framework: ^0.1.0` e trocar o próprio bootstrap, em missão dele.

## Veredito

**PUBLICAÇÃO HOMOLOGADA.**

## SHAs integrados

| Item | SHA |
|---|---|
| Framework P2 | `38cca45ccf216cbbd1ac3bf5e209ae51305fff93` |
| Skeleton P2 | `52f73cbb749d06c65f8cb9b301088045107a681e` |
| Código funcional aprovado na P2 | `210355faf8b10c31350c109185ebd0ee8ebcaf66` |
| Candidato e alvo da tag | `213df5ffc1c59cc8cd22a1539f2e3f8b3325800d` |

## Preflight de integração

Executado antes da tag, com clones públicos nos SHAs exatos da P2 (Windows, PHP 8.5.13). **Aprovado.**

| Verificação | Resultado |
|---|---|
| `tools/framework-check.php` do Skeleton, com o SHA do Framework fixado | Instalação, lint, testes e PHPStan aprovados |
| Projeto de produção sem `require-dev`, com autoload autoritativo | Instalado; `composer audit` sem avisos; plataforma compatível |
| Bootstrap | Aplicação do Skeleton montada por `FrameworkPreset` |
| Container e serviços | Configuração, container, aplicação e logging próprios de cada instância |
| Isolamento | Duas aplicações no mesmo processo; encerrar uma não afeta a outra; container não pode ser reutilizado |
| Servidor PHP real | `/` e `/health` 200; `/missing`, `/.env` e `/composer.json` 404; `POST /health` 405 |
| Middleware | Cabeçalhos de segurança presentes, inclusive no 404 |
| Falhas | Boot com erro fica em `FAILED`; configuração inválida responde 500 sem detalhes |
| Caminhos pessoais | Nenhum no Framework nem no Skeleton |

Observação: relatórios de missão antigos distribuídos em `gouveatech/http` 0.1.0 e `gouveatech/mvc` 0.1.0 citam a pasta
padrão `C:\xampp\htdocs`, sem nome de usuário. Essas versões já estão publicadas e esses pacotes estão fora desta missão.

Nenhuma incompatibilidade foi encontrada. O repositório do Skeleton não foi alterado.

## P3: tag e Release

- **Candidato:** muda só documentação, `.gitattributes` e o workflow de release. O diff de `src`, `tests`, `examples`,
  `scripts`, `composer.json`, `composer.lock` e configurações de teste contra `210355f` é vazio.
- **Tag:** `v0.1.0`, anotada, objeto `959acc984c8fb77d4aa37eca7ff4fd5a148d1f3d`, autor Angelo Gouvea. É a única tag.
- **Release:** https://github.com/gouveatech/framework/releases/tag/v0.1.0 (id 499959694, estável), criada pelo
  workflow `Stable release`, run [52164818995](https://github.com/gouveatech/framework/actions/runs/52164818995). Antes de
  publicar, ele confere a tag, o código aprovado, o CHANGELOG, a CI verde e o conteúdo do zip.
- **Artefato:** `gouveatech-framework-v0.1.0.zip`, 19.918 bytes, SHA-256
  `74ae39c971a597d2dd2512d035ec4ff244044704c92d5340ffcc72512eb1c87a`, igual ao arquivo `.sha256` publicado.
- **Conteúdo:** 15 arquivos. Testes, scripts, CI, `composer.lock`, relatórios de missão e `docs/ai` ficam de fora.
- **Metadados do GitHub:** descrição, endereço do Packagist e tópicos atualizados; a descrição anterior dizia "in
  preparation".

## P4: as seis provas

| Prova | Evidência |
|---|---|
| A. Página canônica | https://packagist.org/packages/gouveatech/framework aponta para `github.com/gouveatech/framework` |
| B. Versão e referências | `v0.1.0` com source e dist em `213df5ffc1c59cc8cd22a1539f2e3f8b3325800d` |
| C. Atualização automática | A página mostra "This package is auto-updated." |
| D. Webhook | Um único, id `730685009`, para `https://packagist.org/api/github`, com "Last delivery was successful.". Depois do push de `4b344cf`, o `dev-main` do Packagist passou a `4b344cf44f2c3e3cb5a0ace16efe2d80b902efa0`, igual ao `main`, sem ação manual |
| E. Instalação pública | `composer require gouveatech/framework:0.1.0` em projeto vazio, sem repositório local: 10 pacotes estáveis, sem avisos de segurança; prova funcional aprovada nos dois modos de autoload |
| F. Integridade | `git archive` da tag, zip da Release, zipball do Packagist e `vendor` instalado têm os mesmos arquivos. A instalação por source fica no mesmo commit, com `src` e `examples` iguais |

O cadastro usou a sessão já autorizada do proprietário. Nenhum token ou credencial foi criado. A lista detalhada de entregas
do webhook pede reautenticação no GitHub e não foi aberta; a prova D usa o estado mostrado na página e a sincronização.

## CI e testes

| Execução | Commit | Resultado |
|---|---|---|
| Framework CI [52164248638](https://github.com/gouveatech/framework/actions/runs/52164248638) | `213df5f` | 16/16 |
| Framework CI [52165406509](https://github.com/gouveatech/framework/actions/runs/52165406509) | `4b344cf` | 16/16 |
| Published package regression [52165406623](https://github.com/gouveatech/framework/actions/runs/52165406623) | `4b344cf` | 16/16 |

A regressão usa só o pacote baixado do Packagist:

- suíte da tag (42 testes) em PHP 8.1 a 8.5, Ubuntu e Windows, com os dois modos de autoload: 10 jobs;
- consumidor sem `require-dev` em PHP 8.1 e 8.5, Ubuntu e Windows: 4 jobs;
- Skeleton `52f73cb` montado sobre o pacote publicado, em PHP 8.1 e 8.5, com lint, testes e PHPStan: 2 jobs.

Localmente, no candidato: `composer validate --strict`, lint, 42 testes com 218 asserções, PHPStan máximo sem erros,
`composer audit` sem avisos, consumidor aprovado e Code Audit sem achados.

## Commits

| Commit | Conteúdo |
|---|---|
| `213df5f` | Preparação da release 0.1.0 |
| `4b344cf` | Regressão do pacote publicado |

Os pushes foram normais. Este relatório está em um commit posterior, só de documentação.

## Bloqueios e pendências

Nenhum bloqueio. O catálogo de pacotes do ADM não foi atualizado, porque esta missão proíbe alterar o ADM; falta registrar
nele o `gouveatech/framework` 0.1.0.

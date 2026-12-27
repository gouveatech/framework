# GT-FRAMEWORK-090 — Framework P1

## Retomada

- Feito e provado: preset Core + HTTP, testes unitários/integração e consumidor isolado aprovados em Windows/PHP 8.5.13.
- Decisão fechada: runtime obrigatório somente Core e HTTP; módulos de aplicação continuam explícitos e opcionais.
- Bloqueio atual: CI pública e SHA do commit ainda pendentes de commit/push.
- Próximo passo: commitar com identidade autorizada, enviar por fast-forward e registrar o run da CI.

## Resultado

Status desta evidência: **candidato P1 local aprovado; CI pública pendente**. Não houve tag, GitHub Release, cadastro ou alegação de homologação pública do próprio Framework. O consumidor automatizado usa o checkout local apenas para o candidato ainda não publicado e baixa todas as dependências externas de versões estáveis do Packagist.

O repositório iniciou em `0874ff1a8d327ed3a2ca4955920991d540911437`, igual a `origin/main`. O SHA do commit funcional e o run público da CI serão registrados após o push. A árvore e o remoto foram atualizados com `git fetch origin` antes da publicação.

## Arquitetura e contrato

O pacote é uma biblioteca Composer real (`type: library`) e oferece duas classes próprias:

- `GouveaTech\Framework\FrameworkPreset::create(...)` cria a composição sem inicialização implícita.
- `GouveaTech\Framework\FrameworkApplication` expõe o Core, estado, `boot()`, `httpKernel()` e `shutdown()`.

`FrameworkPreset` usa a API pública de Core: recebe configuração, container e ambiente opcionais; usa instâncias novas de `ConfigRepository`, `Container` e `Environment([])` por padrão; registra módulos e o provider HTTP; e registra os providers declarados pelo consumidor. A inicialização só ocorre em `boot()`. Core valida dependências e ordena providers; a falha deixa a aplicação em estado `FAILED`. O kernel HTTP só é acessível após o boot.

Entradas de módulos, providers e middleware precisam ser listas de objetos que implementam os contratos declarados. A composição não lê superglobais, não procura classes no filesystem, não carrega `.env`, não instancia módulos opcionais por presença em `vendor/` e não cria singleton global. O consumidor pode fornecer container/configuração/ambiente e uma fábrica PSR-17 compartilhada compatível com as regras do provider HTTP.

## Dependências e compatibilidade

Runtime obrigatório:

| Pacote | Restrição | Classificação |
|---|---:|---|
| `php` | `>=8.1 <8.6` | Plataforma |
| `gouveatech/core` | `^0.1.0` | Essencial: Application, Container PSR-11, Module, ServiceProvider e ExecutionScope |
| `gouveatech/http` | `^0.1.0` | Essencial: PSR-7/15, Router, HttpKernel e provider HTTP |

HTTP já depende de Core. PSR-11, PSR-7/15 e Nyholm PSR-7 são transitivos. Não são runtime obrigatório MVC, Console, banco, sessão, autenticação, autorização, tenant, cache, eventos, logging, UI ou produtos especializados. Esses pacotes estão classificados em `docs/ARCHITECTURE.md`; só são instalados/usados quando o consumidor os escolhe. O `require-dev` fixa versões estáveis para os testes de integração e ferramentas, não para o runtime do consumidor.

Compatibilidade declarada e configurada na CI: PHP 8.1–8.5, Ubuntu e Windows. Execução local concluída nesta evidência: Windows, PHP 8.5.13, Composer 2.9.5. As outras combinações dependem do run público da matriz e não são inferidas do teste local.

## Integrações e provas

O consumidor descartável foi criado por `composer consumer`. Somente o candidato Framework usa um repositório `path` temporário (`dev-main` do checkout, sem alias); Core e HTTP e todas as demais dependências vieram de releases estáveis públicas do Packagist. Não foi usado repositório local para essas dependências. O teste removeu seu próprio diretório temporário após verificar caminho direto, marcador e ausência de symlink.

O lock do consumidor resolveu 10 pacotes. Evidências de Core e HTTP:

| Pacote | Versão | `source.reference` | `dist.reference` |
|---|---:|---|---|
| `gouveatech/core` | `v0.1.0` | `e03116a64232126ba6fedffca6709a9e9142c47c` | igual ao source |
| `gouveatech/http` | `v0.1.0` | `caa27f3def185970f5f816efff54e8eaab0c6091` | igual ao source |

O consumidor passou `composer validate --strict`, `composer audit` online, verificação de plataforma e geração do classmap autoritativo. O runtime sem `require-dev` carregou 111 classes, confirmou a ausência dos pacotes opcionais/de desenvolvimento e executou um request PSR-7, recebendo `framework-runtime-ok`.

Os testes locais exercitaram: estado independente entre duas aplicações; bootstrap explícito, resolução de serviço e resposta HTTP; preservação da fábrica PSR-17; validação de listas e tipos; rejeição fail-closed de dependência ausente; MVC+HTTP; ordem de providers Console/Events; Session+Authentication+Authorization e negação por padrão; Cache+Logging dentro de ExecutionScope; DataLayer+Persistence com SQLite em memória; isolamento de TenantScope entre escopos; e uso opcional do Validator.

## Qualidade local

Executado em Windows / PHP 8.5.13 / Composer 2.9.5:

| Verificação | Resultado |
|---|---|
| `composer validate --strict` | PASSOU |
| `composer lint` | PASSOU; 10 arquivos PHP |
| PHPUnit | PASSOU; 12 testes, 47 assertions, sem skips/warnings/risky |
| PHPStan nível máximo, sem baseline | PASSOU; sem erros |
| `composer audit --locked` | PASSOU; sem avisos de vulnerabilidade |
| Exemplos minimal, optional e fail-closed | PASSOU |
| Consumidor candidato isolado e autoload autoritativo | PASSOU |
| `gtaudit.py scan --changed` | PASSOU; 26 arquivos, zero achados |
| Ubuntu, PHP 8.1–8.4 e CI pública | NÃO EXECUTADO nesta evidência local; aguardando CI |
| `git-meta` do commit | PENDENTE; executar antes do push conforme protocolo |

## Limitações e atenção para P2

- Este candidato ainda não tem tag, Release ou versão Packagist. A prova do consumidor é da árvore local do Framework, não uma instalação pública do próprio pacote.
- Não há Skeleton, Starter Kit, descoberta automática de módulos, leitura automática de ambiente, política pronta de autenticação/autorização/CSRF, resolução automática de tenant ou integração implícita com banco.
- `ExecutionScope` controla ciclo de vida; não concede autorização nem garante isolamento de tenant sem configuração da aplicação.
- Providers de terceiros podem executar I/O durante o bootstrap; o Framework não inspeciona sua implementação. A construção padrão do preset não executa I/O.
- A P2 independente deve conferir a matriz de dependências e seus refs públicos, a ordem real dos providers, o comportamento de shutdown/falhas, as substituições de PSR-17 e a alegação de consumidor sem dependências de desenvolvimento.

## CI, SHAs e encerramento

SHA funcional, SHA final após atualização documental e URL/ID da CI pública serão acrescentados depois do push e da confirmação do run. Não publicar enquanto a matriz estiver pendente ou houver achado corrigível.

Nenhum caminho do ADM, `integration/i1`, `integration/i2`, outro pacote, aplicação comercial ou produção foi alterado por esta missão. A contagem Packagist permanece sem alteração. Não foram criadas tags ou Releases.

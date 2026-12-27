# GT-FRAMEWORK-091: auditoria P2 do Framework

## Retomada

- Feito e provado: auditoria independente, 8 achados corrigidos, CI pública 16/16 no SHA funcional `210355faf8b10c31350c109185ebd0ee8ebcaf66`.
- Decisões fechadas: um container por aplicação; `Environment` não vai para o container; runtime próprio limitado a Core e HTTP.
- Bloqueio atual: nenhum.
- Próximo passo: P3 (tag e publicação), somente com autorização do proprietário.

## Veredito

**APROVADO** para seguir à etapa de publicação, depois das correções abaixo. Não houve tag, GitHub Release, publicação no
Packagist nem deploy. O pacote ainda não pode ser instalado do Packagist, e isso não foi testado nem alegado.

## Base auditada

| Item | Valor |
|---|---|
| SHA funcional da P1 | `2c3a124982469067d59b3dc336000305309275d9` |
| HEAD entregue pela P1 | `4ca8657f6bb9ecad5a6985f5b1bbc3b25969f973` |
| SHA funcional da P2 | `210355faf8b10c31350c109185ebd0ee8ebcaf66` |
| Skeleton usado na compatibilidade | `1646ce87ce167e1c4a585230b6140e317e857a43` |

O código foi examinado e sondado antes da leitura do relatório da P1.

## Achados

Todos foram corrigidos nesta missão.

| # | Severidade | Defeito | Correção |
|---|---|---|---|
| 1 | Alta | Um serviço que pedia `ConfigRepository` no construtor recebia uma configuração nova e vazia. O mesmo valia para `Container`; `ContainerInterface` e `Application` não resolviam. | O preset registra no container os quatro objetos da própria aplicação. |
| 2 | Alta | Duas aplicações podiam usar o mesmo container. Se o boot da segunda falhasse, o container da primeira era fechado enquanto ela seguia como `RUNNING`. | `create()` recusa o container que já pertence a outra aplicação. |
| 3 | Média | Um `FrameworkApplication` montado à mão podia entregar o kernel HTTP de outra aplicação. | `httpKernel()` exige a aplicação em `RUNNING`; o construtor passou a ser interno. |
| 4 | Média | Dependência oculta: o código usava `psr/http-server-middleware` sem declarar. | Declarados `psr/http-server-middleware` e `psr/container`, este usado pela correção 1. |
| 5 | Média | O teste do consumidor falhava em checkout sem branch, como o de um pull request. | O consumidor foi reescrito e passou em um clone sem branch. |
| 6 | Baixa | O PHPStan não analisava `scripts/` nem a faixa de versões do PHP. | Os dois foram incluídos, no nível máximo e sem baseline. |
| 7 | Média | A cobertura era rasa: parte da integração só verificava se o serviço existia, e o consumidor não atendia por servidor HTTP nem conferia o conteúdo do pacote. | Testes por requisições reais e consumidor novo, descritos abaixo. |
| 8 | Baixa | Faltava documentar `reporter`, `psr17Factory`, o encerramento após falha e a posse do container. | Documentação atualizada. |

Limitação do Core, documentada em `ARCHITECTURE.md`: o Core só chama `shutdown()` nos providers cujo boot começou. Se um
registro falha, os que tinham sido apenas registrados não são avisados. Por isso `register()` não deve abrir conexões,
arquivos ou travas.

Verificado e sem defeito: PSR-17 incompleta ou conflitante, provider HTTP duplicado, ciclo e dependência ausente, módulo
para outra versão do Core, configuração compartilhada entre aplicações, encerramento durante uma requisição.

## Mudanças de contrato

Para o marco de integração:

1. O container passa a conter `Application`, `ConfigRepository`, `Container` e `Psr\Container\ContainerInterface`. Um
   provider que tente registrar `Application`, `ConfigRepository` ou `Container` entrará em conflito. Nenhum pacote
   GouveaTech presente no workspace faz isso.
2. `create()` lança `InvalidArgumentException` se o container já pertence a outra aplicação, ou se tem um
   `ConfigRepository` ou `Container` diferente. Registrar antes a mesma instância continua permitido.
3. `httpKernel()` lança `InvalidApplicationStateException`, do Core, fora de `RUNNING`. Ela estende `RuntimeException`.
4. O construtor de `FrameworkApplication` é interno.
5. Há dois requisitos novos, só de interfaces: `psr/container ^2.0` e `psr/http-server-middleware ^1.0`. Ambos já eram
   instalados por Core e HTTP; o conjunto instalado não mudou.

As assinaturas dos métodos públicos não mudaram.

## Matriz de contratos

| Pacote | O que foi exercitado |
|---|---|
| Core | Ciclo de vida, ordem inversa no encerramento, falhas de boot, escopos simultâneos com Fibers |
| HTTP | Rotas, middleware, erros ocultos ao cliente e enviados ao `reporter`, servidor PHP real |
| Session, Authentication | Login por HTTP, senha errada (401), sessão apresentada em outro tenant (401 e sessão encerrada), adaptador ausente (503) |
| Authorization | 200 com permissão, 403 sem permissão, negação por padrão |
| Multitenant | Tenant pelo host, tenant desconhecido (404), contexto limpo após a requisição |
| DataLayer, Persistence | Gravação, rollback e conexão por escopo em SQLite temporário |
| Events, Logging | Evento só após o commit; falha registrada uma vez |
| Console, Cache | Comando executado com a configuração da aplicação e valor lido do cache |
| MVC | Controller criado pelo container e view com escape de HTML |
| Validator | Entrada inválida recusada (422) antes da autenticação |

## Regressão

A suíte passou de 12 testes e 47 asserções para 42 testes e 218 asserções. Com o código da P1 no lugar do atual, 13 dos 41
testes então existentes falharam, o que cobre os achados 1, 2 e 3. O achado 4 é conferido pela lista exata de pacotes do
consumidor e pela declaração em `composer.json`; o 5, pela execução em clone sem branch.

## Consumidor descartável

`composer consumer` instala o último commit em dois projetos temporários, sem `require-dev`, com autoload autoritativo e
diretório do Composer vazio: um pelo zip (dist), outro pelo Git (source). Os demais pacotes vêm do Packagist.

- São instalados exatamente 10 pacotes; em todos, a referência de source é igual à de dist.
- Core `v0.1.0`: `e03116a64232126ba6fedffca6709a9e9142c47c`. HTTP `v0.1.0`: `caa27f3def185970f5f816efff54e8eaab0c6091`.
- O código de Core, HTTP e Framework é igual nas duas formas de instalação.
- Reinstalar não altera nada em relação ao `composer.lock`.
- O pacote não leva testes, scripts, CI nem relatórios de missão, e não contém caminhos pessoais.
- O servidor PHP respondeu 200, 404 e 500; o texto da exceção não apareceu na resposta.

O primeiro commit do consumidor (`e8e6364`) falhava em `/health` porque a aplicação de teste não registrava o próprio
serviço. Foi corrigido em `210355f`, antes do push.

## Segurança

- Falha no boot não deixa kernel nem container utilizáveis, e a aplicação não pode ser reaproveitada.
- `ExecutionScope` controla só a vida dos objetos. Autorização e tenant dependem dos pacotes próprios e da aplicação.
- `Environment` fica fora do container porque pode conter segredos.
- `composer audit --locked`: nenhum aviso. Dados de teste todos fictícios.

## Compatibilidade

| Ambiente | Resultado |
|---|---|
| Windows local, PHP 8.1.25, 8.2.30, 8.3.30, 8.4.20 e 8.5.13 | Lint, testes, PHPStan, exemplos e consumidor aprovados |
| CI, PHP 8.1 a 8.5, Ubuntu e Windows | 10 jobs aprovados |
| CI, consumidor em PHP 8.1 e 8.5, Ubuntu e Windows | 4 jobs aprovados |
| CI, Composer audit e Code Audit com metadados Git | 2 jobs aprovados |
| Skeleton `1646ce8` em clone descartável, usando este Framework | Lint, testes e PHPStan aprovados |

O repositório do Skeleton não foi alterado. A troca do bootstrap dele por `FrameworkPreset` continua dependendo da
publicação deste pacote.

## Commits e CI

| Commit | Conteúdo |
|---|---|
| `3a5e4ec` | Correções de código, dependências e testes de regressão |
| `a86de22` | Integração por requisições reais |
| `e8e6364` | Consumidor, PHPStan e CI |
| `1a27a2b` | Documentação |
| `210355f` | Ajuste da aplicação de teste do consumidor |

CI do SHA funcional: [run 52152855112](https://github.com/gouveatech/framework/actions/runs/52152855112), 16/16 jobs. Os
pushes foram normais, sem reescrita de histórico. Este relatório está em um commit posterior, só de documentação.

## Pendências

Nenhum defeito conhecido em aberto. A publicação cabe ao proprietário autorizar.

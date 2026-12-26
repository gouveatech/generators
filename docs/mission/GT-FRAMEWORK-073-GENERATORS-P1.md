# GT-FRAMEWORK-073-GENERATORS-P1

## Retomada

- Implementação P1 e nove comandos `make:*` publicados em `main`; SHA funcional `d7b6222b372273b86a26e5ae6e65d11d666ad21d`.
- Contratos e versões estáveis conferidos; suíte local e CI pública 51867653122 passaram.
- Remoto canônico sincronizado; sem bloqueio técnico aberto dentro do escopo P1.
- Próximo: auditoria independente P2; tag, Release e Packagist permanecem fora do escopo desta missão.

## Escopo entregue

Pacote e repositório canônicos: [`gouveatech/generators`](https://github.com/gouveatech/generators), Composer `gouveatech/generators`. O commit funcional aprovado é `d7b6222b372273b86a26e5ae6e65d11d666ad21d`, publicado por push normal em `main`. A branch remota foi conferida no mesmo SHA. Não foram criadas tag, GitHub Release ou versão no Packagist.

A P1 registra nove comandos no contrato de `gouveatech/console:^0.1.1`:

| Comando | Saída inicial |
|---|---|
| `make:migration Nome --migration-version YYYYMMDDHHMMSS` | Migration anônima compatível com `MigrationInterface`; `up()` e `down()` lançam exceção até serem implementados. A versão UTC é entrada explícita para manter determinismo. |
| `make:controller Nome` | Controller com `ControllerResponder`; ação retorna HTTP 501 até ser implementada. |
| `make:repository Nome` | Classe com `DataLayer\Connection` injetada; consultas ficam a cargo da aplicação. |
| `make:validator Nome` | `Schema` vazio e `ValidationResult`, sem regras de negócio presumidas. |
| `make:policy Nome` | Policy sem suporte e com voto `ABSTAIN`, sem conceder acesso por padrão. |
| `make:component Nome` | Componente MVC com título textual escapado por `RenderContext::text()`. |
| `make:job Nome` | Handler de Queues que lança exceção até receber implementação. |
| `make:command Nome` | `CommandInterface` que lança exceção até receber implementação. |
| `make:test Nome` | Teste PHPUnit inicial que verifica autoload da classe indicada. |

`MakeCommands::register()` recebe um `CommandRegistry`, raiz de projeto existente, namespace base e diretório-fonte, registra os comandos e devolve o mesmo registry. Todos aceitam `--dry-run`; comandos não migration aceitam um sufixo `--namespace`. Identificadores e segmentos são validados e convertidos de modo previsível para namespace e caminho relativos.

Os templates usam `declare(strict_types=1)`, tipos explícitos e os contratos públicos disponíveis das versões estáveis. O runtime depende somente de PHP `>=8.1 <8.6` e `gouveatech/console:^0.1.1`. Authorization, DataLayer, MVC, Persistence, Queues, Testing e Validator são dependências de desenvolvimento e sugestões opcionais para quem usar os respectivos templates. A resolução de desenvolvimento registrada no lockfile foi: Console 0.1.1, Authorization 0.1.0, DataLayer 0.2.0, MVC 0.1.0, Persistence 0.2.0, Queues 0.1.0, Testing 0.1.0 e Validator 0.1.0. Todas são versões estáveis públicas.

## Segurança e determinismo

- A raiz de destino é fixada ao registrar comandos; a CLI não aceita escolher caminhos arbitrários.
- Rejeita traversal, caminho absoluto, nome de dispositivo reservado do Windows, segmentos symlink/junction detectados, classe inválida, namespace inválido, caminho relativo inválido e destino já existente.
- Escrita monta primeiro o arquivo temporário no diretório de destino, grava e verifica o conteúdo, e publica por hard link no mesmo diretório sem substituir um arquivo existente. Se o filesystem não fornecer esse comportamento sem substituição, a operação falha fechada. `--dry-run` não cria nem altera arquivos.
- Conteúdo gerado não depende de relógio, aleatoriedade, caminho absoluto da máquina ou ordenação variável. A versão da migration é obrigatória, explícita e validada.
- Testes adversos cobrem nomes e namespaces inválidos, traversal e caminhos absolutos, arquivo existente, destino inválido, preview sem escrita, determinismo e sintaxe do PHP produzido.

O gerador não infere schema, SQL, regras de autorização, payload de jobs, rotas ou comportamento de domínio. CRUD e scaffolding completo de aplicações não fazem parte desta P1. Com classmap Composer autoritativo, a aplicação deve executar `composer dump-autoload -o` depois de criar classes.

## Verificações e evidências

- `composer validate --strict`: válido.
- `composer check`: passou; lint de 14 arquivos PHP, PHPUnit 25 testes/141 asserções sem testes pulados, PHPStan no nível máximo e Composer audit online sem avisos de segurança.
- Exemplo de registro: `php examples/register-commands.php --help`; listou os nove comandos. O smoke test no runtime mínimo (`composer install --no-dev`) confirmou Console 0.1.1 como única dependência direta e executou help e previews de controller e migration.
- `gtaudit.py scan --changed`: 28 arquivos, zero achados. `scan generators --fail-on low`: zero achados em todos os 28 arquivos.
- `gtaudit.py git-meta --range HEAD --config .../policy.json`: um commit verificado, zero achados. O remoto estava vazio antes do primeiro push; por isso o intervalo de origem foi `HEAD`.
- CI pública [`51867653122`](https://github.com/gouveatech/generators/actions/runs/51867653122): sucesso, 11/11 jobs. Incluiu PHP 8.1–8.5 em Ubuntu e Windows, mais Code Audit e git-meta. Todos os jobs e etapas reportaram sucesso.
- A CI da primeira revisão documental no `main`, [`51868121538`](https://github.com/gouveatech/generators/actions/runs/51868121538), também passou em 11/11 jobs.
- Plataforma local: Windows, PHP 8.5.13. A matriz pública cobre as demais combinações previstas.

Limitação de evidência: o ambiente Windows local não permitiu criar fixture física de symlink para teste direto. O código verifica segmentos linkados; os testes cobrem traversal e caminhos hostis, mas não se declara aqui execução local de uma tentativa física de symlink. Não foram executados testes manuais do proprietário.

## Estado e próxima etapa

A missão P1 está implementada, commitada e sincronizada no GitHub. A homologação independente P2 pelo Claudinho permanece como próxima etapa. O catálogo ADM registra o avanço sem elevar a contagem Packagist, que permanece 43. Esta missão não autorizou publicação de pacote.

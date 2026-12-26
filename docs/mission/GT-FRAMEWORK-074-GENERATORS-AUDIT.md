# GT-FRAMEWORK-074-GENERATORS-AUDIT — Auditoria independente P2

**Retomada**
- Feito e provado: 6 defeitos corrigidos no SHA funcional `3167599`. CI 51872253592 aprovada em 17/17, e as 6 regressões falham no código da P1 na CI pública.
- Decisões fechadas: na falta de hard link, a publicação usa criação exclusiva (nunca rename); `ProjectWriter::assertWritable()` foi adicionado; o repository gerado usa `protected readonly`.
- Bloqueio atual: o catálogo do ADM está reservado pelo Capivara (missão 075). O texto para a seção 34 está na seção 10.
- Próximo passo: P3/P4 (tag, Release e Packagist) em missão própria.

| Campo | Valor |
|---|---|
| Missão | GT-FRAMEWORK-074-GENERATORS-AUDIT (Onda 2, Raia 2D, P2) |
| Auditor | Claudinho (Claude Code); a implementação P1 é do Capivara |
| Data | 25/12/2026 |
| SHA funcional P1 auditado | `d7b6222b372273b86a26e5ae6e65d11d666ad21d` (HEAD documental `0f8e4f2`) |
| SHA funcional aprovado | `316759920471d081b08b5f07e4f90694cea6a0ce` |
| CI do SHA funcional | [51872253592](https://github.com/gouveatech/generators/actions/runs/51872253592), 17/17 jobs aprovados |
| Total Packagist | Permanece em 43. Sem tag, Release ou cadastro. |

## 1. Contratos auditados

Os templates foram conferidos contra o código das versões públicas instaladas:

| Comando | Contrato usado | Conferência |
|---|---|---|
| `make:migration` | Persistence `MigrationInterface::up/down(Connection)` e o nome de arquivo do `MigrationDiscoverer` (`[0-9]{14}_[a-z][a-z0-9_]{0,175}.php`) | `up()` e `down()` lançam `LogicException`. O arquivo é descoberto pelo `MigrationDiscoverer`. |
| `make:controller` | MVC `ControllerResponder::empty(int)` | Responde 501 com corpo vazio, executado com um `ResponseFactory` real. |
| `make:repository` | DataLayer `Connection` | Não presume SQL nem schema: tem só o construtor. **D1** |
| `make:validator` | Validator `Schema::make([])->validate()` e `ValidationResult` | Não inventa regras: `passes()` é true e `validated()` devolve `[]`, sem repassar campos não validados. |
| `make:policy` | Authorization `AuthorizationPolicyInterface`, `AuthorizationVote::ABSTAIN` e o nome de regra `[a-z][a-z0-9_.-]{0,63}` do `AuthorizationManager` | `supports()` é false e `vote()` devolve ABSTAIN. **D2** |
| `make:component` | MVC `ComponentInterface::render` e `RenderContext::text()` | Renderizado pelo `ViewRenderer` real, o título `<script>…" onclick="x` sai escapado. |
| `make:job` | Queues `JobHandlerInterface::handle(JobContext, array)` | Lança `LogicException`. |
| `make:command` | Console `CommandInterface::execute` | Lança `LogicException`. O `Application` converte isso em saída com código de erro 70 e nunca em sucesso. |
| `make:test` | PHPUnit `TestCase` | Contra uma classe gerada, o teste gerado passa no PHPUnit do consumidor. |

Contratos do Console:
- `ArgumentDefinition` é obrigatório por padrão.
- `--migration-version` é obrigatório: quando falta, a saída é 64 com "Option '--migration-version' is required".
- `GenerationException` estende `ConsoleException`, que sai com 1. Uma opção desconhecida sai com 64.

## 2. Defeitos encontrados

Cada defeito tem uma regressão automatizada. Ela foi reproduzida no código da P1 com `scripts/reproduce-p1.php`, que carrega o `src/` extraído de `d7b6222` por `git archive` e exige que todos os testes selecionados falhem.

| Id | Gravidade | Defeito | Impacto | Correção |
|---|---|---|---|---|
| D1 | Média | O repository gerado falha no PHPStan máximo com `property.onlyWritten`. | Contraria a promessa da P1 de código limpo no PHPStan máximo. O projeto consumidor fica vermelho logo após o `make:repository`. | `protected readonly Connection $connection` na classe `final`, com o mesmo encapsulamento, já que ela não pode ser estendida. |
| D2 | Média | `make:policy` aceita nomes cujo `name()` ultrapassa os 64 caracteres da Authorization. O nome tem até 64 caracteres e o snake_case dele, até cerca de 127, somados a `_policy`. | `AuthorizationManager` lança `UnexpectedValueException` assim que a policy passa a declarar suporte, e o erro só aparece em runtime. | O gerador recusa a geração quando o nome da regra passaria de 64 caracteres. O nome mais longo aceito gera uma regra válida de exatamente 64. |
| D3 | Baixa | `--dry-run` sai com 0 e mostra a prévia de um destino que a gravação real recusa: arquivo existente ou segmento ocupado. | Um script que usa o preview como verificação prévia recebe falso sucesso. | `ProjectWriter::assertWritable()` faz uma verificação somente-leitura; o preview falha com a mesma mensagem e saída 1. |
| D4 | Média | Em filesystem sem hard link (FAT, exFAT, pastas compartilhadas de VM e de rede), toda gravação falha com a mensagem falsa "could not be published without replacing an existing path". | O gerador fica inutilizável nesses ambientes e o diagnóstico engana. | Se `link()` falhar e o destino não existir, o arquivo é publicado por criação exclusiva (`fopen 'x'`, `O_EXCL`). Ela falha diante de qualquer caminho existente, symlink pendente inclusive, então a garantia de não sobrescrever se mantém. O conteúdo é verificado por SHA-256 e um arquivo incompleto é removido. Rename nunca é usado. |
| D5 | Baixa | Uma gravação que falha depois de criar diretórios deixa esses diretórios vazios para trás. | Sobra estado parcial no projeto. | A gravação registra os diretórios que criou e, em caso de falha, remove só esses, do mais profundo para o mais raso, e só se continuarem vazios. |
| D6 | Baixa | No PHP 8.1, o snake_case usa `strtolower()`, que segue o locale C. Com `tr_TR.ISO-8859-9`, `I` vira o byte `0xFD`. | Determinismo quebrado: nome de migration fora do padrão do Persistence e nome de policy inválido. | Conversão para minúsculas só em ASCII (`strtr`). |

Prova na CI pública (job *Linux filesystem*, run 51872253592):

```
FAILS ON P1  AuditRegressionTest::testEveryGeneratedTemplatePassesPhpstanAtTheMaximumLevel   (D1)
FAILS ON P1  AuditRegressionTest::testPolicyNamesStayWithinTheAuthorizationRuleNameContract  (D2)
FAILS ON P1  AuditRegressionTest::testDryRunFailsExactlyWhereTheWriteWouldBeRefused          (D3)
3 of 3 regression tests fail on the P1 source (PHPUnit exit 1).
FAILS ON P1  LinuxFilesystemTest::testAFilesystemWithoutHardLinksStillPublishesWithoutReplacement (D4)
FAILS ON P1  LinuxFilesystemTest::testAFailedWriteRemovesOnlyTheDirectoriesItCreated           (D5)
2 of 2 regression tests fail on the P1 source (PHPUnit exit 2).
FAILS ON P1  DeterminismTest::testLowercasingDoesNotDependOnTheLocale                          (D6, PHP 8.1)
1 of 1 regression tests fail on the P1 source (PHPUnit exit 1).
```

- D1, D2 e D3 também foram reproduzidos localmente no Windows (PHP 8.5.13): 3 de 3.
- D6 não se reproduz no Windows (o UCRT turco devolve ASCII) nem no PHP 8.2 ou superior, onde `strtolower()` não depende de locale. Por isso a reprodução de D6 roda só no PHP 8.1 em Linux.
- Com a correção, todos os testes passam nas duas versões do job Linux (8.1 e 8.5).

## 3. Verificado sem defeito

**Caminhos hostis.** São recusados sem gravar nada:
- traversal, caminhos absolutos (`/x` e `C:/x`), separador `\` no diretório-fonte;
- nomes reservados (`CON`, `NUL`, `COM1`, `LPT9`) e segmentos terminados em ponto ou espaço;
- caracteres de controle, NUL e Unicode adverso (fullwidth, zero-width, RLO);
- namespaces vazios ou com `\\` duplo;
- nomes que começam com minúscula ou dígito.

No Windows 11, COM0 e LPT0 não são reservados: o teste físico criou os dois sem erro.

**Symlinks e junctions.** Todos são recusados sem tocar no alvo:
- Linux, com teste físico na CI: segmento que é symlink para fora ou para dentro da raiz, alvo que é symlink para arquivo externo, symlink pendente e raiz do projeto como symlink.
- Windows: junction (criada sem privilégio). O PHP 8.5 informa `is_link() === false` para a junction, e ela cai no ramo "occupied by a non-directory". A recusa ocorre, só a mensagem é menos específica.

**Hard link.**
- Um destino que já é hard link para um arquivo externo é recusado, e o arquivo externo continua intacto.
- A publicação por `link()` nunca substitui nada, porque falha com EEXIST.

**Concorrência.**
- Em 10 rodadas manuais com 3 processos por arquivo, houve exatamente 1 vencedor e nenhum `.gtgen-*` restante.
- O teste automatizado faz 3 rodadas com 4 processos sincronizados: 1 `created` e 3 `GenerationException`, com conteúdo íntegro.

**Determinismo.**
- Os SHA-256 de referência dos 9 templates são iguais nos 10 jobs (PHP 8.1 a 8.5, Ubuntu e Windows).
- Projetos em diretórios diferentes geram arquivos byte a byte iguais.
- A ordem dos argumentos (`Name --namespace X`, `--dry-run --namespace X Name` e `--namespace=X`) não muda a saída.
- Nada vem de relógio, de dado aleatório ou do caminho do projeto: a versão da migration é entrada explícita.

**`--dry-run`.** Não cria diretório nem arquivo. A prévia é byte a byte igual ao arquivo gravado depois (`cmp`).

**Caminho longo no Windows.** Um namespace com 698 caracteres e 12 segmentos gerou o arquivo corretamente.

## 4. Consumidores Composer

`scripts/consumer-check.php` roda na CI em Ubuntu e Windows, com PHP 8.1 e 8.5. Os 4 jobs foram aprovados.

1. **Consumidor mínimo**, só com runtime:
   - o Composer instala apenas `gouveatech/console` e `gouveatech/generators`;
   - os 9 comandos gravam os arquivos, recusam a segunda gravação com saída 1, e os arquivos passam no `php -l`.
2. **Consumidor completo**, com Authorization, DataLayer, MVC, Persistence, Queues, Validator e nyholm/psr7 públicos:
   - os 9 arquivos são gerados e o classmap autoritativo é refeito (`setClassMapAuthoritative(true)` conferido);
   - **9 verificações de comportamento**: escaping do component, 501 do controller, nome e abstenção da policy, validator sem regras e sem repassar campos, job, command e migration que lançam exceção, repository sem SQL;
   - **PHPStan máximo** sem erros nos arquivos gerados;
   - o teste gerado por `make:test` passa no PHPUnit do consumidor;
   - o comportamento é verificado de novo com o autoload padrão.

Runtime mínimo confirmado: PHP `>=8.1 <8.6` e `gouveatech/console:^0.1.1`. Nenhuma dependência obrigatória foi adicionada.

## 5. Testes

| Suite | Resultado |
|---|---|
| Principal (`composer check`) nos 10 jobs PHP 8.1–8.5 × Ubuntu/Windows | 37 testes / 292 asserções em cada job, sem nenhum pulado (`--fail-on-skipped`) |
| Linux filesystem (`phpunit.linux.xml.dist`) com PHP 8.1 e 8.5 | 5 testes / 42 asserções |
| Locale turco instalado (`audit-074-locale`) com PHP 8.1 e 8.5 | 1 teste / 3 asserções |
| Reprodução na P1 | 6 de 6 falham (D6 apenas no PHP 8.1, como esperado) |
| Consumidores | 4 jobs; 18 verificações de comportamento, PHPStan máximo e o teste gerado em cada um |

A suíte passou de 25 testes e 141 asserções para 37 testes e 292 asserções. Testes novos:
- `tests/Audit/AuditRegressionTest.php`, com D1 a D3;
- `tests/Code/DeterminismTest.php`, com os SHA-256 de referência, diretórios diferentes, ordem dos argumentos e D6;
- `tests/Filesystem/AdversarialPathsTest.php`, com hard link, junction ou symlink, Unicode e controle, concorrência e `GeneratedFile`;
- `tests/Linux/LinuxFilesystemTest.php`, com symlinks físicos, D4 e D5.

Verificações locais no Windows (PHP 8.5.13):
- `composer check` aprovado (validate strict, lint de 24 arquivos, PHPUnit, PHPStan máximo, audit e exemplo);
- consumidor completo aprovado;
- reprodução na P1: 3 de 3.

## 6. CI

[51872253592](https://github.com/gouveatech/generators/actions/runs/51872253592) no commit `3167599`: **17/17 com sucesso**.

| Grupo | Jobs |
|---|---|
| Qualidade, PHP 8.1 a 8.5 em Ubuntu e Windows | 10 |
| Linux filesystem (FAT por loop mount, locale tr_TR.ISO-8859-9, symlinks e permissões, reprodução na P1), PHP 8.1 e 8.5 | 2 |
| Consumidor Composer, Ubuntu e Windows com PHP 8.1 e 8.5 | 4 |
| Code Audit v1.1.0 e git-meta | 1 |

Code Audit local: 21 arquivos, 0 achados. git-meta `origin/main..HEAD`: 0 achados.

## 7. Limitações remanescentes

- **Corrida de diretório (TOCTOU).** Um processo local com escrita no projeto pode trocar um diretório por um link entre a verificação e a publicação. A API portátil do PHP não oferece operações relativas a um handle de diretório (`openat`). É risco residual, documentado no THREAT-MODEL, e exige um atacante que já tenha escrita na árvore do desenvolvedor.
- **Publicação sem hard link.** Na criação exclusiva o arquivo fica visível enquanto é gravado (é pequeno, verificado e removido se falhar). Esse caminho só foi exercitado em FAT montado no Linux. exFAT, SMB e vboxsf não foram testados fisicamente.
- **Junctions no Windows.** A recusa ocorre, mas com a mensagem "occupied by a non-directory" em vez de "Symbolic links and junctions", porque o PHP informa `is_link() === false`. O comportamento é seguro.
- **Maiúsculas e minúsculas no Windows.** No Windows, `--namespace billing` grava em `src/Billing` se essa pasta já existir, com namespace `App\billing`, e isso quebra o PSR-4 no Linux. É um erro de entrada do usuário e o gerador não normaliza o caso.
- **`make:test`.** O teste gerado afirma que a classe `App\<sufixo>\<Nome>` existe, e falha enquanto ela não existir. Esse é o comportamento declarado.
- Não foram feitos testes manuais do proprietário nem com aparelhos físicos.

## 8. Alterações de contrato

- **Adição:** `ProjectWriter::assertWritable(GeneratedFile): void`.
- **Sem alteração:** as assinaturas existentes, os nomes dos comandos, as opções, os caminhos e os namespaces.
- **Restrição nova:** `make:policy` passa a recusar nomes cuja regra ultrapassaria 64 caracteres; esses nomes já falhavam na Authorization.
- **Template alterado:** o repository passa de `private` para `protected readonly`.
- Nenhuma biblioteca homologada foi alterada.

## 9. Governança

- **NTFS.** O processo roda como `LAB-ADAG\User`, que é o proprietário de `C:\xampp\htdocs\gouveatech`. Nenhuma ACL foi alterada.
- **Git.** Autoria única Angelo Gouvea (noreply), sem coautoria. Push normal.
- **Restrições respeitadas.** Sem tag, Release ou Packagist. Produção não foi alterada.
- **Arquivos de outros agentes.** Os temporários de teste ficaram no scratchpad da sessão e foram removidos. Nada de outro agente foi tocado.

## 10. Catálogo do ADM (pendência de coordenação)

O catálogo não foi alterado, porque está reservado pelo Capivara na missão GT-FRAMEWORK-075-PROFILER-AUDIT (de 25/12 às 21:21 até 26/12 às 09:21). Este parágrafo, pronto para ser acrescentado ao fim da seção 34 por quem tiver a reserva, não altera a seção do Profiler:

> Missão GT-FRAMEWORK-074-GENERATORS-AUDIT (Claudinho, auditoria independente P2 sobre a P1 `d7b6222`): seis defeitos reproduzidos e corrigidos, cada um com uma regressão que falha no código da P1, comprovado na CI pública. **D1:** o repository gerado falhava no PHPStan máximo. **D2:** `make:policy` aceitava nomes acima dos 64 caracteres da Authorization. **D3:** `--dry-run` aprovava destinos que a gravação recusa. **D4:** sem hard link (FAT), toda gravação falhava com mensagem falsa; agora usa criação exclusiva, sem sobrescrever. **D5:** uma falha deixava diretórios vazios. **D6:** snake_case dependente do locale no PHP 8.1. Resultado: 37 testes/292 asserções, hashes de referência iguais em Ubuntu e Windows, symlinks e FAT físicos no Linux, concorrência entre processos e consumidores Composer (mínimo e completo, com PHPStan máximo nos arquivos gerados e classmap autoritativo). SHA funcional aprovado `316759920471d081b08b5f07e4f90694cea6a0ce`: CI [51872253592](https://github.com/gouveatech/generators/actions/runs/51872253592), 17/17. Sem tag, Release ou cadastro; o total permanece em **43 pacotes**. Relatório: [`GT-FRAMEWORK-074-GENERATORS-AUDIT`](../../generators/docs/mission/GT-FRAMEWORK-074-GENERATORS-AUDIT.md).

## 11. Veredito

**GENERATORS P2 APROVADO PARA RELEASE.** SHA funcional `316759920471d081b08b5f07e4f90694cea6a0ce`, CI 51872253592 com 17/17.

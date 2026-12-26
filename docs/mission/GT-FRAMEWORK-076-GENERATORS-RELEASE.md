# GT-FRAMEWORK-076 — Generators v0.1.0: release e homologação Packagist (P3/P4)

**Retomada**
- Feito e provado: tag `v0.1.0` → `48f0c45`, Release com ZIP+SHA-256, Packagist registrado com webhook único funcional, published.yml 16/16, integridade quádrupla idêntica.
- Decisões fechadas: run autoritativo exclui só `TemplateContractsTest::testGeneratedFilesLoadAgainstStablePublicFrameworkContracts` (classmap autoritativo não carrega classe criada após o dump, semântica do Composer).
- Bloqueio atual: nenhum.
- Próximo passo: nenhum na biblioteca; catálogo ADM seção 34 atualizado (ver §10).

**Veredito: GENERATORS v0.1.0 PUBLICADO E HOMOLOGADO NO PACKAGIST.**

## 1. Entradas

| Item | Valor |
|---|---|
| SHA funcional aprovado na P2 (074) | `316759920471d081b08b5f07e4f90694cea6a0ce` (CI 51872253592, 17/17) |
| Relatório P2 | `bff7434` (CI 51873377629, 17/17) |
| Contrato | PHP `>=8.1 <8.6`, `gouveatech/console ^0.1.1`; demais integrações opcionais |

## 2. Preparação documental

Commit `48f0c45a8916c5a461d8043442f39db89b27c200` "chore(release): prepare Generators 0.1.0".
Ele altera somente README.md (versão atual, instalação, seção Limitations), CHANGELOG.md (0.1.0 — 2026-12-26),
SECURITY.md (versões suportadas) e cria docs/RELEASE-NOTES-v0.1.0.md.

Diff funcional `3167599..48f0c45` restrito a composer.json, composer.lock, src, examples, tests, scripts,
phpunit.xml.dist, phpunit.linux.xml.dist, phpstan.neon.dist e .gitattributes: **vazio**. O mesmo diff é
reverificado em CI pelo release.yml antes de publicar. CI do commit preparatório: 51938616963, 17/17.

## 3. Tag e GitHub Release

| Item | Valor |
|---|---|
| Tag | `v0.1.0`, anotada, objeto `738825114b1404ee4795bbf2ba42cd4366fa51c6` → commit `48f0c45` |
| Tagger | Angelo Gouvea (noreply); git-meta `3167599..v0.1.0`: 0 achados |
| Workflow | `.github/workflows/release.yml` (commit `85eb28a`, CI 51939404528 17/17); run 51939514932 success |
| Release | id 498326797, publicada 2026-12-26T11:13:02Z, draft=false, prerelease=false, única release do repositório |
| ZIP | `gouveatech-generators-v0.1.0.zip`, 78388 bytes, SHA-256 `4b12531ef97b247ead4ccc247950a1c5518a8af7a783d7525339c414d3c67bf8` (`sha256sum -c` OK) |
| Checksum | `gouveatech-generators-v0.1.0.zip.sha256`, 99 bytes |

O push seguinte (`3386bf9`) disparou o release.yml outra vez (run 51940475769, success): a release continuou
única e os assets mantiveram `updated_at` 11:13:02Z, comprovando o caminho idempotente.

## 4. As seis evidências P4

1. **Cadastro público:** https://packagist.org/packages/gouveatech/generators, enviado pela sessão do proprietário, sem token novo; repositório `https://github.com/gouveatech/generators`, não abandonado.
2. **Versão indexada no SHA correto:** `p2/gouveatech/generators.json` → v0.1.0 com source.reference = dist.reference = `48f0c45a8916c5a461d8043442f39db89b27c200`, dist zipball do GitHub, require `php >=8.1 <8.6` + `gouveatech/console ^0.1.1`.
3. **Auto-update:** página do pacote exibe "auto-updated", após GitHub Hook Sync (`/trigger-github-sync/`).
4. **Webhook único e sincronização observada:** um único hook, id 730103934, `https://packagist.org/api/github` (push, repository_advisory); a lista de hooks informa "Last delivery was successful.". Após o push normal de `3386bf96d0c59fc711d461a8becd874dab63e9bc`, o `p2/gouveatech/generators~dev.json` passou a apontar dev-main para esse mesmo SHA, igual a `git ls-remote origin main`, sem atualização manual.
5. **Instalação Composer pública:** projeto limpo, `composer require gouveatech/generators:0.1.0`, sem `repositories`, path, VCS, alias ou dev-main; instalou apenas `gouveatech/console` v0.1.1 e `gouveatech/generators` v0.1.0 (`48f0c45`); `validate --strict` aprovado; `audit` sem advisories.
6. **Integridade:** ver §6.

## 5. Consumidor público e suíte da tag contra o pacote distribuído

Local, com o vendor instalado do Packagist e os testes da tag:
- autoload padrão: **OK (37 testes, 292 asserções)**, com fail-on-skipped/warning/risky/deprecation;
- classmap autoritativo: **OK (36 testes, 275 asserções)**, com a única exclusão documentada na §Retomada.

`published.yml` (commit `3386bf9`, run **51940328236**, **16/16 success**, todos os jobs em `3386bf9`):
- **published-suite**, PHP 8.1–8.5 × Ubuntu/Windows (10 jobs):
  - instala 0.1.0 do Packagist; confere o tipo e o alvo da tag, a versão do lock e source/dist reference;
  - compara `diff -r` entre o git archive e o vendor;
  - roda a suíte com fail-on-skipped e o run autoritativo; publica o JUnit como artefato.
- **published-linux**, PHP 8.1 e 8.5 (2 jobs): FAT real via loop mount, locale `tr_TR.ISO-8859-9` obrigatório, symlinks e umask.
- **published-consumer**, 2 SO × PHP 8.1/8.5 (4 jobs):
  - *runtime mínimo:* só console+generators instalados; nove comandos gerados; segunda geração recusada (sem sobrescrita); dry-run de arquivo existente recusado; namespace hostil `Billing\..\Outside` recusado; `php -l` nos nove arquivos.
  - *runtime completo:* contratos estáveis instalados; código gerado carregado com classmap autoritativo e com autoload padrão; comportamento executado; PHPStan max em src, tests e database; PHPUnit nos testes gerados.

CI do mesmo HEAD: 51940328244, 17/17.

## 6. Integridade da distribuição

| Artefato | Arquivos | Resultado |
|---|---|---|
| `git archive v0.1.0` | 43 | referência |
| ZIP da Release | 43 | idêntico (`diff -r`) |
| Dist do Packagist (zipball, 78516 bytes, SHA-256 `cabba94eb38431ac4cefe7524a96deacc3938d5e2308bcd9d41a3a8aca58df6f`) | 43 | idêntico |
| `vendor/gouveatech/generators` do consumidor | 43 | idêntico |

Hash agregado (sha256 da lista ordenada de hashes por arquivo do archive):
`90fae10985e9be99baacd38934e09300b9f22b668e7896c38a314d99e5eafa61`. Os zips diferem em bytes (GitHub gera
o zipball com prefixo de diretório próprio), não em conteúdo.

## 7. Metadados GitHub (padrão 069)

- Homepage: `https://packagist.org/packages/gouveatech/generators` (antes vazio; a URL responde 200).
- Preservados: a descrição, os 7 tópicos (cli, code-generator, developer-tools, gouveatech, php, php-library, scaffolding), a visibilidade pública, o branch `main` e as seções Releases/Packages.

## 8. Limitações reais (inalteradas, documentadas no README)

- TOCTOU residual entre a verificação e a criação exclusiva por atacante local com escrita no projeto.
- Sistemas de arquivos testados fisicamente: NTFS, ext4, FAT. Não testados: exFAT, SMB, NFS, vboxsf, virtiofs.
- Sensibilidade a maiúsculas depende do sistema de arquivos.
- Junctions do Windows são reportadas como não-diretório.
- `make:test` gera um teste que falha até o sujeito existir.

## 9. Auditoria

Code Audit em cada arquivo commitado: 0 achados. git-meta antes de cada push e da tag: 0 achados.
Sem force push, sem mover tags, sem credenciais novas. Identidade de execução LAB-ADAG\User (proprietário de
`C:\xampp\htdocs\gouveatech`); nenhuma anomalia de propriedade observada.

## 10. Catálogo ADM

Seção 34 atualizada para v0.1.0 publicado e homologado; total Packagist 43 → 44 (commit registrado no ADM).

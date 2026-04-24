# Municípios (`src/cidades/`)

Pastas numeradas na ordem em que os perfis foram consolidados no pacote (referência para priorização e onboarding).

O `composer.json` do pacote inclui em **`classmap`** apenas as pastas com **classes PHP** municipais (`01`–`05`), porque o Composer do projeto costuma fundir só o prefixo curto `iEducar\Packages\BuritiSetup\` → `src/` no autoload global. As pastas `06`–`08` são documentação + stubs (seeders em `database/seeders/Setup/`).

| Pasta | Slug `ieducar:setup` | Código PHP |
|-------|----------------------|-------------|
| `01-itamari` | `itamari-ba` | Sim (`Itamari\`) |
| `02-itaparica-ba` | `itaparica-ba` | Sim (`ItaparicaBa\`) |
| `03-formosa-do-rio-preto-ba` | `formosa-do-rio-preto-ba` | Sim (`FormosaDoRioPretoBa\`) |
| `04-saubara-ba` | `saubara-ba` | Sim (`SaubaraBa\`) |
| `05-central-ba` | `central-ba` | Sim (`CentralBa\`) |
| `06-belem-pa` | `belem-pa` | Stub — seeder em `database/seeders/Setup/` |
| `07-fortaleza-ce` | `fortaleza-ce` | Stub |
| `08-porto-alegre-rs` | `porto-alegre-rs` | Stub |

## Documentação executiva (fora do Git)

1. Copiar `DOC-EXECUTIVO-PACOTE.template.md` → `DOC-EXECUTIVO-PACOTE.md` na raiz do pacote.
2. Em cada pasta desta árvore, copiar `DOC-EXECUTIVO.template.md` → `DOC-EXECUTIVO.md`.

Os ficheiros `*.md` sem sufixo `.template` estão listados em `.gitignore` do pacote.

## Código partilhado

- `src/Shared/` — `MunicipalSetupSupport`, `MunicipalAeeGeralSeeder`, `PackagePaths`, `AbstractInepMunicipalSchoolCsvSynchronizer` (CSV INEP comum).

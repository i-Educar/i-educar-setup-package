# Municípios (`src/cidades/`)

Pastas numeradas na ordem em que os perfis foram consolidados no pacote (referência para priorização e onboarding).

Os slugs do comando `php artisan ieducar:setup <slug>` estão definidos em `src/IeducarSetupProfiles.php`.

O `composer.json` do pacote mapeia cada município com PHP em **PSR-4** (`iEducar\Packages\BuritiSetup\<Municipio>\` → pasta em `src/cidades/…`) e inclui essas pastas em **`classmap`**, para garantir autoload mesmo quando o merge de autoload do projeto host falha.

**Exceção Milagres/BA:** as classes `MilagresBa\*` vivem em `src/MilagresBa/` (caminho canónico do prefixo genérico `BuritiSetup\` → `src/`), para o autoload não depender de mapeamento extra; em `cidades/12-milagres-ba/` ficam só artefactos locais (ex.: doc executiva).

| Pasta | Slug `ieducar:setup` | Código PHP | Notas |
|-------|----------------------|------------|--------|
| `01-itamari` | `itamari-ba` | Sim (`Itamari\`) | |
| `02-itaparica-ba` | `itaparica-ba` | Sim (`ItaparicaBa\`) | |
| `03-formosa-do-rio-preto-ba` | `formosa-do-rio-preto-ba` | Sim (`FormosaDoRioPretoBa\`) | |
| `04-saubara-ba` | `saubara-ba` | Sim (`SaubaraBa\`) | Infantil 5 grupos (creche I–III + pré 4–5), 800 h/200 dias, sequência e turmas |
| `05-central-ba` | `central-ba` | Sim (`CentralBa\`) | |
| `06-belem-pa` | `belem-pa` | Stub — seeder em `database/seeders/Setup/` | Sem classes municipais nesta pasta |
| `07-fortaleza-ce` | `fortaleza-ce` | Stub | Idem |
| `08-porto-alegre-rs` | `porto-alegre-rs` | Stub | Idem |
| `09-tanquinho-ba` | `tanquinho-ba` | Sim (`TanquinhoBa\`) | |
| `10-jaguaripe-ba` | `jaguaripe-ba` | Sim (`JaguaripeBa\`) | |
| `11-amelia-rodrigues-ba` | `amelia-rodrigues-ba` | Sim (`AmeliaRodriguesBa\`) | |
| `12-milagres-ba` | `milagres-ba` | Sim (`MilagresBa\`) em `src/MilagresBa/` | Doc executiva nesta pasta; código municipal na raiz `src/` |
| `13-muniz-ferreira-ba` | `muniz-ferreira-ba` | Sim (`MunizFerreiraBa\`) | CSV `munizferreira-BA.csv`; `MunizFerreiraBaSmeApoioUsersSeeder`; identidade e regra na classe municipal |

## Documentação executiva (fora do Git)

1. Copiar `DOC-EXECUTIVO-PACOTE.template.md` → `DOC-EXECUTIVO-PACOTE.md` na raiz do pacote.
2. Em cada pasta desta árvore, copiar `DOC-EXECUTIVO.template.md` → `DOC-EXECUTIVO.md`.

Os ficheiros `*.md` sem sufixo `.template` estão listados em `.gitignore` do pacote.

## Código partilhado

- `src/Shared/` — `MunicipalSetupSupport`, `MunicipalAeeGeralSeeder`, `PackagePaths`, `AbstractInepMunicipalSchoolCsvSynchronizer` (CSV INEP comum).

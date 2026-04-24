# i-educar-setup-package — visão executiva

> Copie este ficheiro para `DOC-EXECUTIVO-PACOTE.md` (ficheiro ignorado pelo Git) e preencha datas, responsáveis e links internos.

## Finalidade

Pacote Buriti com o comando `ieducar:setup` (perfis por município), `ieducar:matriculas` e seeders municipais sobre a base nacional (`SeederMaster` no app).

## Estrutura resumida

| Área | Conteúdo |
|------|-----------|
| `src/Console/Commands/` | Artisan |
| `src/Shared/` | Helpers de setup municipal (AEE geral opcional, caminhos do pacote) |
| `src/cidades/NN-slug/` | Dados e importadores por município (ordem `NN`) |
| `database/seeders/Setup/` | Seeders municipais + CSVs em `data/` |
| `src/IeducarSetupProfiles.php` | Mapa slug → seeders extra |

## Perfis atuais (`IeducarSetupProfiles`)

- **default-br** — só `SeederMaster`.
- **itamari-ba** … **central-ba** — código PHP em `src/cidades/01`–`05` + seeders em `database/seeders/Setup/`.
- **belem-pa**, **fortaleza-ce**, **porto-alegre-rs** — pastas `06`–`08` em `src/cidades/` (README + doc); seeders stub em `database/seeders/Setup/` até haver classes municipais.

## Riscos e limitações

- Comando bloqueado em `APP_ENV=production`.
- CSVs e constantes municipais não substituem conferência Educacenso/Censo.
- AEE “geral” depende de `Database\Seeders\AeeSeeder` no app (`MunicipalAeeGeralSeeder`).

## Autoload (`classmap` em `cidades/`)

O Composer do projeto costuma expor só o prefixo curto `iEducar\Packages\BuritiSetup\` → `src/`. As classes em `src/cidades/NN-*/` estão também em **`classmap`** no `composer.json` do pacote para serem descobertas no `vendor/`. Após alterar o pacote, em instalações que puxam o Buriti pelo GitHub é preciso **publicar uma versão** do pacote com esse `composer.json` e correr `composer update buriti/i-educar-setup-package` no app (o `composer.lock` deve refletir o mesmo `autoload`).

## Próximos passos sugeridos

- ( ) Unificar lógica duplicada dos CSV Saubara/Central numa classe base, se novos municípios repetirem o formato.
- ( ) Migrar Belém/Fortaleza/Porto para `src/cidades/` quando houver dados PHP dedicados.

## Referências internas

- Equipa: ___
- Repositório / pipeline: ___
- Última revisão deste documento: ___

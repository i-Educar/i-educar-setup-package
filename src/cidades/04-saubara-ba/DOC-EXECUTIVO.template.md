# Saubara/BA — documentação executiva

> Copie para `DOC-EXECUTIVO.md` na mesma pasta (ignorado pelo Git).

| Campo | Valor |
|-------|--------|
| Ordem no pacote | `04-saubara-ba` |
| Slug CLI | `saubara-ba` |
| Seeder | `SaubaraBaSetupSeeder` |
| CSV | `database/seeders/Setup/data/saubara-ba.csv` (espelho opcional no app) |

## Resumo funcional

- Regra **conceitual** S/A/T/I, trimestre (3 etapas), recuperação por etapa, perfis municipais, **AEE geral** (`MunicipalAeeGeralSeeder` → `AeeSeeder` do app), datas fixas de trimestres (`IEDUCAR_SAUBARA_ANO_LETIVO_TRIMESTRES`).

## Stakeholders

- Prefeito / Secretaria: constantes em `SaubaraBaMunicipalData`.
- Revisão técnica: ___

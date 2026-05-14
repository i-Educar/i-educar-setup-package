# Muniz Ferreira/BA — documentação executiva (rascunho)

> Copie para `DOC-EXECUTIVO.md` na mesma pasta (ignorado pelo Git).

| Campo | Valor |
|-------|--------|
| Ordem no pacote | `13-muniz-ferreira-ba` |
| Slug CLI | `muniz-ferreira-ba` |
| Seeder | `MunizFerreiraBaSetupSeeder` |
| CSV escolas | `database/seeders/Setup/data/munizferreira-BA.csv` |
| Dados municipais | `MunizFerreiraBaMunicipalData` |

## Pendências antes de produção

1. Nome oficial da secretaria, prefeito(a), secretário(a) e ato/portaria em `MunizFerreiraBaMunicipalData`.
2. Calendário letivo oficial: `periodosTrimestres()` e `ANO_TRIMESTRES`.
3. Preencher `munizferreira-BA.csv` (layout INEP: col. 15 = ações ambientais Sim/Não; col. 16 = regulamentação/ato).
4. Revisar regra de avaliação no seeder (hoje: quantitativa média 5,0 + trimestre, alinhada ao rascunho).

## Resumo funcional (quando completo)

- Identidade institucional, regra quantitativa (média 5,0), módulo trimestral, escolas via CSV e pipeline municipal (perfis, AEE, calendário).

## Contactos / referências

- Responsável técnico: ___
- Última revisão: ___

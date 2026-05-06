# Tanquinho/BA — documentação executiva

> Copie para `DOC-EXECUTIVO.md` na mesma pasta (ignorado pelo Git).

| Campo | Valor |
|-------|--------|
| Ordem no pacote | `09-tanquinho-ba` |
| Slug CLI | `tanquinho-ba` |
| Seeder | `TanquinhoBaSetupSeeder` |
| CSV escolas | `database/seeders/Setup/data/tanquinho-BA.csv` |
| Dados municipais | `TanquinhoBaMunicipalData` |

## Resumo funcional

- Identidade institucional (Secretaria Municipal), regra quantitativa (**média 5,0**), módulo **trimestral** (3 etapas) e datas oficiais 2026.
- Sincronização de escolas via CSV (INEP, endereço, zona, e-mail).
- Pipeline padrão municipal após escolas: configuração escolar, **perfis**, **AEE geral** (quando aplicável), sequência de enturmação e calendário.

## Riscos / validação

- Conferir se o CSV está atualizado (INEP, e-mails e zona urbana/rural).
- Validar `ANO_TRIMESTRES` e as datas/`dias_letivos` em `TanquinhoBaMunicipalData::periodosTrimestres()`.

## Contactos / referências

- Responsável técnico: ___
- Última revisão: ___


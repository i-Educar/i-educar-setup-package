# Milagres/BA — documentação executiva

> Copie para `DOC-EXECUTIVO.md` na mesma pasta (ignorado pelo Git).

| Campo | Valor |
|-------|--------|
| Ordem no pacote | `12-milagres-ba` |
| Slug CLI | `milagres-ba` |
| Seeder | `MilagresBaSetupSeeder` |
| CSV escolas | `database/seeders/Setup/data/milagres.csv` |
| Dados municipais | `MilagresBaMunicipalData` |

## Resumo funcional

- Identidade da **Secretaria Municipal de Educação e Cultura**, regra **mista** (numérica + conceitual IC/EC/C), **parecer descritivo por etapa (geral)**, média **5,0**, frequência **75%**, **sem recuperação paralela por trimestre** (recuperação no fim do ano, conforme rede).
- Módulo **trimestral** (3 etapas) e datas/`dias_letivos` no calendário municipal (`ANO_TRIMESTRES`).
- Sincronização de escolas via CSV. Colunas **15** (ações ambientais Sim/Não) e **16** (ato/regulamentação) alinhadas ao `AbstractInepMunicipalSchoolCsvSynchronizer`.
- Pipeline padrão municipal após escolas (config escolar, perfis, AEE geral, etc.).

## Riscos / validação

- Conferir CSV (INEP, e-mails, zona) e código IBGE `2921302` na tabela `cities`.
- Ajustar `ANO_TRIMESTRES` se o calendário oficial mudar de ano civil.

## Contactos / referências

- Responsável técnico: ___
- Última revisão: ___

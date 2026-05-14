# Amélia Rodrigues/BA — documentação executiva

> Copie para `DOC-EXECUTIVO.md` na mesma pasta (ignorado pelo Git).

| Campo | Valor |
|-------|--------|
| Ordem no pacote | `11-amelia-rodrigues-ba` |
| Slug CLI | `amelia-rodrigues-ba` |
| Seeder | `AmeliaRodriguesBaSetupSeeder` |
| CSV escolas | `database/seeders/Setup/data/ameliarodrigues-BA.csv` |
| Dados municipais | `AmeliaRodriguesBaMunicipalData` |

## Resumo funcional

- Identidade institucional (Secretaria Municipal), regra quantitativa (**média 5,0**), módulo **trimestral** (3 unidades letivas) e calendário 2026 informado pela rede.
- Sincronização de escolas via CSV (INEP, endereço, zona, e-mail). **Importante:** colunas 15 e 16 do CSV seguem o leitor do `AbstractInepMunicipalSchoolCsvSynchronizer` (15 = ações ambientais Sim/Não; 16 = ato/regulamentação).
- Pipeline padrão municipal após escolas: configuração escolar, **perfis**, **AEE geral** (quando aplicável), sequência de enturmação e calendário.
- Rodapé institucional com normas de avaliação (EI qualitativa; demais etapas mista com média 5,0; 3 unidades; recuperação).

## Riscos / validação

- Conferir se o CSV está atualizado (INEP, e-mails e zona urbana/rural).
- Validar `ANO_TRIMESTRES` e as datas/`dias_letivos` em `AmeliaRodriguesBaMunicipalData::periodosTrimestres()`.

## Contactos / referências

- Responsável técnico: ___
- Última revisão: ___

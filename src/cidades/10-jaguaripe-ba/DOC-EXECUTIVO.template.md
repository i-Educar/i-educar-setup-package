# Jaguaripe/BA — documentação executiva

> Copie para `DOC-EXECUTIVO.md` na mesma pasta (ignorado pelo Git).

| Campo | Valor |
|-------|--------|
| Ordem no pacote | `10-jaguaripe-ba` |
| Slug CLI | `jaguaripe-ba` |
| Seeder | `JaguaripeBaSetupSeeder` |
| Dados municipais | `JaguaripeBaMunicipalData` |
| Usuários SME-Apoio | `JaguaripeBaSmeApoioUsersSeeder` |
| Prefeito(a) | Fábio Nonato Barbosa |
| Secretário(a) | Ivonei de Oliveira dos Santos |
| Portaria | nº 03 de 02 de janeiro de 2025 |

## Resumo funcional

- Avaliação **mista**: numérica (média 5,0) + conceitual (IC/EC/C) para Ed. Infantil, Ciclo de Alfabetização e EJA.
- EJA com conceitos distintos: parcial (C/EC/AC/SC) e final (PC/EP/PI).
- **3 trimestres**, recuperação paralela ao final de cada semestre e recuperação final.
- Pipeline padrão municipal: configuração escolar, perfis de usuário, AEE geral e calendário.
- Usuária SME-Apoio: Géssica Muricy Santana (login=CPF, troca obrigatória no primeiro acesso).

## Riscos / validação

1. CEP padrão (`44457-000`) — confirmar com SME.
2. Escolas não foram importadas por CSV neste setup inicial; cadastrar manualmente ou fornecer planilha INEP.
3. Conceitos EJA (AC/SC e PC/EP/PI) devem ser revisados com a coordenação pedagógica.

## Contatos / referências

| Papel | Nome |
|-------|------|
| Secretário(a) Educação | Ivonei de Oliveira dos Santos |
| SME-Apoio (operacional) | Géssica Muricy Santana |
| E-mail de referência | gmsedcjaguaripe@gmail.com |

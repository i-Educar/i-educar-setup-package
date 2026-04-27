# Instalação — buriti/i-educar-setup-package

Este guia pressupõe um projeto **i-Educar** já clonado, com PHP **≥ 8.3**, Composer e banco de dados configurados (`.env`).

## 1. Requisitos

| Item | Versão / nota |
|------|----------------|
| PHP | ≥ 8.3 |
| Laravel / Illuminate | compatível com i-Educar 2.10 / 2.11 |
| i-Educar | migrations e instalação base conforme documentação oficial |
| Extensões PHP | as exigidas pelo i-Educar (PDO, pgsql, etc.) |

O pacote declara apenas `illuminate/support`; o restante (Eloquent, modelos legados, `SeederMaster`) vem do **aplicativo**.

## 2. Adicionar o pacote com Composer

### 2.1. A partir do GitHub (recomendado para deploy)

No `composer.json` do i-Educar:

```json
"repositories": [
    {
        "type": "vcs",
        "url": "https://github.com/JaderGabriel/i-educar-setup-package.git"
    }
],
"require": {
    "buriti/i-educar-setup-package": "^1.0"
}
```

Execute:

```bash
composer update buriti/i-educar-setup-package
```

> Para repositório privado ou SSH, configure credenciais do Git ou use `composer config` conforme a documentação do Composer.

### 2.2. Desenvolvimento com cópia local (path)

```json
"repositories": [
    {
        "type": "path",
        "url": "packages/buriti/i-educar-setup-package"
    }
],
"require": {
    "buriti/i-educar-setup-package": "@dev"
}
```

```bash
composer update buriti/i-educar-setup-package
```

## 3. Descoberta do Laravel

O `composer.json` do pacote registra `BuritiSetupServiceProvider` em `extra.laravel.providers`. Após o `composer update`, o Laravel deve carregar o provider automaticamente.

Se necessário:

```bash
php artisan package:discover
```

## 4. Verificar os comandos

```bash
php artisan list | grep ieducar
```

Saída esperada (entre outros):

- `ieducar:setup`
- `ieducar:matriculas`

## 5. Primeira execução do setup

1. Garanta que o banco está migrado e que existe instituição/seed base quando o perfil municipal exigir (mensagens de erro do seeder indicam o que falta).
2. Rode o perfil desejado:

```bash
php artisan ieducar:setup default-br
```

Para um município com seed específico:

```bash
php artisan ieducar:setup itamari-ba
```

### Sequência de enturmação (infantil/fundamental)

Durante o `ieducar:setup`, o pacote garante a **sequência correta de anos/séries** para enturmação em `pmieducar.sequencia_serie` para cursos de **Educação Infantil** e **Ensino Fundamental** disponíveis no ano vigente, tomando como referência os cursos presentes nas turmas do ano anterior.

## 6. Matrículas de teste

Somente após turmas/anos letivos configurados:

```bash
php artisan ieducar:matriculas --por-turma=10
```

Use `--force` apenas se precisar popular anos que já tenham matrículas. Veja [`docs/COMANDOS.md`](docs/COMANDOS.md).

## 7. Problemas comuns

| Sintoma | Ação |
|---------|------|
| Comando não aparece | `composer dump-autoload` e `php artisan package:discover` |
| Erro ao referenciar `SeederMaster` | Confirme que o projeto possui `Database\Seeders\SeederMaster` |
| Instituição `cod_instituicao=1` ausente | Rode migrations/seeders base do i-Educar antes do perfil municipal |
| CSV Itaparica não encontrado | Coloque `itaparica-ba-escolas.csv` em `database/seeders/Setup/data/` **dentro do pacote** (ou ajuste o seeder em fork) |

## 8. Licença

Uso sob **GPL-2.0-or-later** — leia [`LICENSE`](LICENSE).

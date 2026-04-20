# buriti/i-educar-setup-package

Pacote Laravel para o [i-Educar](https://github.com/portabilis/i-educar) que disponibiliza:

- **`php artisan ieducar:setup`** — configuração por **perfil municipal** (slug `cidade-uf`), executando o seed nacional (`SeederMaster` do projeto) e, opcionalmente, seeders específicos do município.
- **`php artisan ieducar:matriculas`** — geração de **matrículas de teste** (com notas e faltas) para laboratório e relatórios.

Compatível com i-Educar **2.10** e **2.11** (PHP **8.3+**, Laravel **11/12**).

## Licença

Este pacote é distribuído sob os termos da **GNU General Public License v2.0 ou posterior**. Veja o arquivo [`LICENSE`](LICENSE).

## Instalação

Instruções detalhadas em **[`INSTALL.md`](INSTALL.md)**.

Resumo com Composer (repositório VCS):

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

Desenvolvimento local (path):

```json
"repositories": [
    { "type": "path", "url": "packages/buriti/i-educar-setup-package" }
],
"require": {
    "buriti/i-educar-setup-package": "@dev"
}
```

Após `composer update`, execute `php artisan package:discover` (geralmente automático). O provider `BuritiSetupServiceProvider` registra os comandos no console.

## Uso rápido

```bash
# Padrão nacional (sem seed municipal extra)
php artisan ieducar:setup

# Perfil municipal (exemplo)
php artisan ieducar:setup itaparica-ba

# Matrículas de teste (por turma, anos em aberto sem matrícula)
php artisan ieducar:matriculas --por-turma=10
```

## Documentação

| Documento | Conteúdo |
|-----------|----------|
| [`INSTALL.md`](INSTALL.md) | Requisitos, instalação e verificação |
| [`docs/COMANDOS.md`](docs/COMANDOS.md) | Referência dos comandos Artisan |
| [`docs/PERFIS-MUNICIPAIS.md`](docs/PERFIS-MUNICIPAIS.md) | Slugs, seeders e novos perfis |
| [`docs/INTEGRACAO.md`](docs/INTEGRACAO.md) | Dependências do app e extensão do pacote |

## Requisitos do projeto hospedeiro

- Aplicação i-Educar com migrations aplicadas e seed base quando necessário.
- O comando `ieducar:setup` invoca `Database\Seeders\SeederMaster` do **próprio projeto**; alguns perfis municipais também utilizam `Database\Seeders\PerfisUsuariosMunicipioSeeder` e modelos `App\Models\*`.

## Autores

Buriti — ver [`composer.json`](composer.json).

# Setup i-Educar (perfis municipais)

Comandos `ieducar:setup` e `ieducar:matriculas` com perfis municipais (slug) para popular e configurar a instalação.

Composer: `buriti/i-educar-setup-package`

## Para que serve

Padroniza a carga inicial e a geração de matrículas de ensaio conforme o perfil do município, reduzindo setup manual repetitivo.

## Desenho de funções

| Função | Entrega |
| --- | --- |
| ieducar:setup | Configuração/carga conforme slug do município |
| ieducar:matriculas | Geração de matrículas de apoio a testes/demo |
| Perfis por slug | Variantes reutilizáveis de município |

## Quem usa

- Equipe de implantação
- QA / demonstração

## Integrações

- Setup município base
- Núcleo i-Educar

## Compatibilidade

| Produto | Versão |
| --- | --- |
| **i-Educar** | **2.12.x** |
| **i-Diário** | Portabilis i-Diário (API / SSO do núcleo) |
| Pacote | `1.8.1` |

Declarado em `composer.json` → `extra.ieducar` / `extra.idiario`.

## Documentação

| Documento | Uso |
| --- | --- |
| `INSTALL.md` / `docs/` | Instalação e detalhe técnico (quando existir) |

---

Licença: **GPL-2.0-or-later** · Organização [i-Educar](https://github.com/i-Educar)

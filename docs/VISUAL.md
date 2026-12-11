# Visual do painel

O painel usa um tema próprio, mais limpo que o padrão do Filament:
- cartões com borda fina em vez de sombra;
- menu lateral discreto, com os títulos dos grupos em caixa alta pequena;
- títulos menores;
- fonte Geist;
- cinza neutro (Zinc) e destaque índigo.

**Modo escuro:** é o padrão. Cada usuário pode trocar para claro ou "sistema" no menu do avatar; a escolha fica
salva no navegador.

## Onde mexer

| O quê | Onde |
| --- | --- |
| Cores, fonte, modo padrão, largura do menu | `app/Providers/Filament/AdminPanelProvider.php` (`colors`, `font`, `defaultThemeMode`, `sidebarWidth`) |
| Desenho (bordas, menu, tabelas, login) | `public/css/theme.css` |
| Telas de relatório no painel | `public/css/reports.css` (o `theme.css` ajusta só os cartões) |

- **Cor de destaque:** troque `Color::Indigo` por outra paleta de `Filament\Support\Colors\Color`, ou por um hex
  (`'#4f46e5'`). Não passe valor vindo do banco sem validar (aviso da documentação do Filament).
- **Fonte:** o Filament carrega a fonte pela Bunny Fonts (CDN compatível com a LGPD/GDPR). Para servir do próprio
  servidor, use `LocalFontProvider` com os arquivos em `public/fonts`.

## Por que um CSS simples e não um tema do Vite

O Filament recomenda `php artisan make:filament-theme`, que compila um CSS com Tailwind via `npm run build`. Aqui o
deploy não roda o Vite (`public/build` fica fora do git), então o tema é um arquivo CSS comum, registrado como asset
do painel.

Funciona porque o CSS do Filament fica dentro de `@layer`, e as regras fora de layer sempre vencem. Por isso
**uma propriedade definida no estado normal também vence o `:hover`/`:focus` do Filament**: ao mudar
fundo ou borda de algo que tem estado, defina os estados também.

Pela mesma razão, classes utilitárias do Tailwind (`grid`, `p-4`, `text-sm`) **não funcionam** em views próprias:
o CSS do Filament só traz o que os componentes dele usam. Em view própria, prefira os componentes do Filament
(`x-filament::section`, `button`, `callout`, `input`, `empty-state`) e, para o layout, as classes `lm-*` do
`theme.css`:
- `lm-stack`, `lm-grid`, `lm-filters`: empilhar blocos, grade de cartões e filtros lado a lado;
- `lm-card`: cartão com borda;
- `lm-table`: tabela simples;
- `lm-list`: lista de linhas;
- `lm-muted`, `lm-strong`: texto secundário e destaque.

Os relatórios usam as classes `rp-*` do `reports.css`.

## O que não muda

As impressões (relatórios, ficha de matrícula, documentos) têm CSS próprio e não carregam o tema do painel.

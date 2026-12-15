# Identidade visual — Direção A, "Clínico sóbrio"

- **Decisão do dono do produto:** D-026 (2026-12-09), estendida pela D-050 (2026-12-11, [estilo moderno](#d-036--estilo-moderno))
- **Vale para:** `frontend/app` e `frontend/site`. O backoffice (Filament, ADR-0016) usa só a cor primária no tema.
- **Origem:** escolhida entre três direções desenhadas no canvas [OdontoApp — Direções visuais](https://claude.ai/artifact/BpoCvGZCZiJugyKXx8HTZk) (privado do dono do produto).

## Princípios

- Azul-petróleo sobre muito branco. Passa confiança de consultório e não compete com o conteúdo.
- Telas densas e cantos discretos: o sistema é usado o dia todo pela recepção e pelos dentistas.
- Cor só para ação, seleção e status. O resto é neutro.
- Acessibilidade mínima WCAG AA: texto com contraste de 4,5:1, foco visível e navegação por teclado.

## Tokens

Viram o `@theme` do Tailwind em `frontend/packages/ui` (ADR-0006). Os nomes abaixo são a proposta para o código.

### Cores

| Token | Valor | Uso |
|---|---|---|
| `primary` | `#0B6E7F` | Botão principal, link, item ativo do menu |
| `primary-strong` | `#08525F` | Hover, texto sobre `primary-soft` |
| `primary-soft` | `#E6F2F4` | Fundo de item ativo, dia de hoje na agenda |
| `danger` | `#B42318` | Erro de campo, ação destrutiva |
| `text` | `#12202B` | Texto principal |
| `text-muted` | `#4A5B68` | Texto secundário, rótulos |
| `border` | `#D9E1E6` | Bordas de cartão e divisórias |
| `border-input` | `#B9C6CF` | Borda de campo e botão secundário |
| `surface` | `#FFFFFF` | Cartões, campos |
| `background` | `#F5F8FA` | Fundo da página |

### Status do agendamento (RN-AGE-030)

| Status | Fundo | Texto | Marca |
|---|---|---|---|
| Agendado | `#EEF2F6` | `#3B4A5A` | `#7D8FA0` |
| Confirmado | `#E3F0FB` | `#0F4C81` | `#2F7CC0` |
| Atendido | `#E4F4EA` | `#1D6B3A` | `#2E9455` |
| Faltou | `#FDEFE3` | `#8F420A` | `#D9731F` |
| Cancelado | `#F1F1F1` | `#666666` | `#A3A3A3`, nome riscado |
| Compromisso | `#F0EEF8` | `#4A3F7A` | `#8A7CC8` |
| Bloqueio | `#F3F5F7` | `#4A5B68` | `#9AA8B3` |

O status nunca é indicado só pela cor: a etiqueta sempre traz o nome.

### Tipografia

- Família: **IBM Plex Sans** (pesos 400, 500, 600 e 700), servida pelo próprio app. Não usar o Google Fonts em produção, por causa da CSP do ADR-0006.

| Papel | Tamanho | Peso |
|---|---|---|
| Título de página | 28 px | 700 |
| Título de seção | 18–20 px | 600–700 |
| Texto | 14–15 px | 400 |
| Rótulo de campo | 13 px | 500 |
| Legenda, metadados | 12 px | 400 |

### Forma e espaço

- Cantos: 6 px (campos, botões), 8 px (cartões), 4 px (etiquetas de status).
- Altura de controles: 40 px (botões), 38 px (campos), 36 px (barra de ferramentas).
- Espaçamento em múltiplos de 4 px.
- Sem sombras fortes; a separação vem da borda.

## D-050 — Estilo moderno

- **Decisão do dono do produto:** D-050 (2026-12-11). Aprovada a proposta "Site: página inicial repaginada", e o mesmo estilo passa a valer em todos os protótipos.
- **O que continua:** a D-026 inteira, com cor principal `#0B6E7F`, IBM Plex Sans, cores de status e tokens de texto e borda.
- **O que muda:** onde esta seção e "Forma e espaço" divergem, vale esta seção.

### Tokens novos

| Token | Valor | Uso |
|---|---|---|
| `gradient-dark` | `linear-gradient(160deg, #053038 0%, #0A5866 55%, #0B6E7F 100%)` | Hero do site, barra lateral da aplicação, login e telas públicas em tela cheia |
| `gradient-dark-alt` | `linear-gradient(135deg, #053038, #0B6E7F)` | Faixas e painéis menores (chamada final do site, coluna lateral do cadastro) |
| `accent` | `#7FD9CB` | Destaque **só sobre fundo escuro**: selo, ícone do item ativo, foco, check |
| `shadow-soft` | `0 1px 2px rgba(16,40,48,.04), 0 4px 16px rgba(16,40,48,.06)` | Cartões sobre `background` |
| `shadow-float` | `0 18px 40px rgba(2,24,29,.35)` a `0 30px 80px rgba(2,24,29,.45)` | Só no que flutua: cartão sobre o gradiente, modal, menu suspenso |

### Forma

| Elemento | Canto |
|---|---|
| Campos e botões | 8 px (6 px nos controles pequenos de barra de ferramentas) |
| Cartões | 12–16 px |
| Painéis grandes | 18–24 px |
| Chips e etiquetas de status | 999 px |

- Títulos com `letter-spacing: -0.02em` e escala maior: página da aplicação 30 px; seção do site 40 px; hero 56 px.
- A aplicação usa o estilo com contenção: barra lateral no gradiente, conteúdo em `background`, cartões brancos com `shadow-soft`. As telas continuam densas.
- Item ativo da barra lateral: fundo branco a 14 %, texto branco, barra de 3 px e ícone em `accent`. Itens inativos em `#D5ECF0`.
- Cabeçalho de tabela em caixa alta, 11,5 px, `letter-spacing: .05em`, fundo `#F7FAFB`; linha com destaque leve ao passar o mouse.
- Login, recuperação de senha e convite: gradiente em tela cheia, com o formulário num cartão branco de canto 20 px e `shadow-float`.

### Regras de uso

- `accent` nunca vai em texto sobre fundo claro (contraste 1,6:1 com branco).
- Texto pequeno sobre o gradiente: branco ou `#D5ECF0`. `#A9D3DA` e `#BFE3E8` só em texto grande ou na parte escura (até `#0A5866`).
- O foco sobre fundo escuro usa contorno `accent`; sobre fundo claro, `primary`.

### Contrastes conferidos (WCAG AA)

| Texto | Fundo | Razão | Uso permitido |
|---|---|---|---|
| `#FFFFFF` | `#0B6E7F` (ponto mais claro do gradiente) | 5,91 | Qualquer texto |
| `#D5ECF0` | `#0B6E7F` | 4,81 | Qualquer texto |
| `#D5ECF0` | `#053038` | 11,50 | Qualquer texto |
| `#FFFFFF` | item ativo (branco 14 % sobre `#0A5866`) | 5,73 | Qualquer texto |
| `#7FD9CB` | `#053038` | 8,54 | Qualquer texto |
| `#7FD9CB` | `#0B6E7F` | 3,57 | Só ícone, borda ou texto ≥ 24 px |
| `#053038` | `#7FD9CB` | 8,54 | Selo "Mais escolhido" |
| `#A9D3DA` | `#0B6E7F` | 3,67 | Só texto grande |
| `#4A5B68` | `#F5F8FA` | 6,59 | Texto secundário no fundo da página |
| `#08525F` | `#E6F2F4` | 7,71 | Item ativo em fundo claro |

As cores de status da agenda não mudam e passam de 5:1 nos seus fundos (a menor é Cancelado, 5,08).

### Celular: menu retrátil

- Até 800 px de largura, a barra lateral some e vira gaveta.
- Barra do topo fixa, no gradiente, com botão de menu (`aria-expanded`) e o logo.
- A gaveta abre pela esquerda (280 px, no máximo 86% da tela), com sombra de flutuação e fundo escurecido atrás.
- Fecha ao escolher uma opção, ao tocar no fundo ou no X.
- Com `prefers-reduced-motion`, abre sem animação.

## Ainda em aberto

- Logo e marca: "OdontoApp" só em texto até haver logo.
- Modo escuro: fora da v1.
- Uso em tablet no consultório: a definir ao prototipar a ficha do paciente.
- Contrastes: conferir com ferramenta ao levar os tokens para o código.

# Identidade visual — Direção A, "Clínico sóbrio"

- **Decisão do dono do produto:** D-026 (2026-12-09)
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

## Ainda em aberto

- Logo e marca: "OdontoApp" só em texto até haver logo.
- Modo escuro: fora da v1.
- Uso em tablet no consultório: a definir ao prototipar a ficha do paciente.
- Contrastes: conferir com ferramenta ao levar os tokens para o código.

# PRD-005 — Anexo: lista padrão do catálogo

Lista que toda clínica nova recebe (RN-CAT-011, D-086). **Aprovada pelo dono do produto em 2026-12-25**, com as 12 escolhas abaixo. No módulo `Catalog`, vira uma classe do domínio, como os modelos de evolução (`DefaultNoteTemplates`, D-080).

## Como foi feita

- Fonte: a migration `2023_02_16_154236_create_procedures` do legado (161 procedimentos de uma clínica real, 90 particulares e 71 do convênio Caixa) e os 18 grupos de `2024_01_27_201647_create_group`. Só código-fonte.
- Resultado: **12 grupos e 124 procedimentos**, todos **sem preço**, só na tabela Particular. 63 têm TUSS, sem repetição. O código interno fica vazio (os do legado eram da clínica de origem).
- Cada um dos 161 itens do legado está contado: entrou (coluna "Legado"), foi juntado a outro (dois ou mais ids na mesma linha) ou ficou de fora (lista no fim).
- Nomes revisados: sem abreviação ("Trat.", "Rest", "RAP", "PSI", "NP"), com acentos e maiúsculas certos, sem marca comercial ("Botox", "Invisalign").
- O TUSS veio do código dos procedimentos da Caixa (formato `81.00.006-5` → `81000065`), sem conferência com a tabela oficial (D-048).

## Escolhas de julgamento

Aceitas como estão pelo dono do produto em 2026-12-25. A coluna "Alternativa" fica como registro do que não foi escolhido.

| Ponto | O que foi feito | Alternativa |
|---|---|---|
| Endodontia particular × Caixa | Juntei "incisivo ou canino" com unirradicular, "pré-molar" com birradicular e "molar" com multirradicular, usando os nomes do TUSS | Manter as duas formas (por dente e por raiz), com 6 procedimentos a mais |
| Coroa sobre implante | Ficaram três: "Coroa de porcelana sobre implante" (TUSS, vinda do grupo Reembolso Caixa) e "Prótese sobre implante em porcelana", com e sem componente | Juntar a do TUSS com a "sem componente" |
| Grupo Reembolso Caixa | O grupo saiu, mas os dois procedimentos dele são coroas comuns e foram para Prótese | Deixar os dois de fora |
| "Aumento de coroa clínica" | O legado usava o mesmo código (`82.00.021-2`) para ele e para "Cirurgia odontológica a retalho"; o TUSS ficou só no primeiro | Conferir o código certo de cada um na tabela TUSS |
| Tracionamento dentário | Foi de Periodontia para Ortodontia | Manter em Periodontia |
| Mini-implante ortodôntico | Foi de Cirurgia para Ortodontia | Manter em Cirurgia |
| Ajuste oclusal | Ficou em Prótese (estava em Dentística e em Prótese) | Dentística |
| Fotografia e modelos ortodônticos | Ficaram em Consulta e diagnóstico | Radiologia |
| "RX interproximal ou periapical" (particular) | Juntado em "Radiografia periapical" | Juntar em "Radiografia interproximal" |
| Clareamento de dente desvitalizado | Ficou em Endodontia (como no legado e no TUSS); os outros clareamentos em Dentística | Todos em Dentística |
| Consulta em estomatologia, periodontite moderada e avançada | Os códigos do legado (`22.80.011-5`, `90.01.513-4`, `90.01.515-0`) não seguem a numeração odontológica do TUSS (81 a 87); entraram como vieram | Deixar o TUSS vazio nos três |
| Pacotes de prótese | "Núcleo em resina, provisório e coroa de porcelana" e "… e onlay" entraram como procedimentos | Deixar de fora (cada clínica monta os seus) |

## Lista

### Consulta e diagnóstico (10)

| Procedimento | TUSS | Legado (id) |
|---|---|---|
| Consulta odontológica inicial | 81000065 | 34, 71 |
| Consulta odontológica de urgência | 81000049 | 124 |
| Consulta em estomatologia | 22800115 | 123 |
| Diagnóstico e planejamento para tratamento odontológico | 81000189 | 125 |
| Diagnóstico por meio de enceramento | 81000243 | 126, 76 |
| Diagnóstico por meio de procedimentos laboratoriais | 81000260 | 127 |
| Diagnóstico e tratamento de halitose | 81000219 | 139 |
| Condicionamento em odontologia | 81000014 | 135 |
| Modelos ortodônticos | 81000308 | 38 |
| Fotografia | 81000278 | 128, 131 |

### Prevenção (4)

| Procedimento | TUSS | Legado (id) |
|---|---|---|
| Profilaxia | 84000198 | 40 |
| Controle de biofilme | 84000163 | 39 |
| Atividade educativa em saúde bucal | 84000139 | 132 |
| Raspagem com ultrassom e profilaxia | — | 72 |

### Radiologia (3)

| Procedimento | TUSS | Legado (id) |
|---|---|---|
| Levantamento radiográfico | 81000294 | 35, 94 |
| Radiografia interproximal (bite-wing) | 81000375 | 36 |
| Radiografia periapical | 81000421 | 37, 95 |

### Dentística (15)

| Procedimento | TUSS | Legado (id) |
|---|---|---|
| Restauração de amálgama – 1 face | 85100099 | 25 |
| Restauração de amálgama – 2 faces | 85100102 | 26 |
| Restauração de amálgama – 3 faces | 85100110 | 27 |
| Restauração de amálgama – 4 faces | 85100129 | 28 |
| Reparo de restauração de amálgama | — | 101 |
| Restauração em resina fotopolimerizável – 1 face | 85100196 | 29, 47 |
| Restauração em resina fotopolimerizável – 2 faces | 85100200 | 30, 46 |
| Restauração em resina fotopolimerizável – 3 faces | 85100218 | 31, 45 |
| Restauração em resina fotopolimerizável – 4 faces | 85100226 | 32 |
| Faceta direta em resina fotopolimerizável | — | 44 |
| Faceta em resina (técnica da matriz transparente) | — | 77 |
| Clareamento caseiro | — | 42 |
| Clareamento de consultório com LED | — | 43 |
| Moldeira para clareamento | — | 100 |
| Gel de manutenção do clareamento, com acompanhamento | — | 99 |

### Endodontia (13)

| Procedimento | TUSS | Legado (id) |
|---|---|---|
| Tratamento endodôntico unirradicular | 85200166 | 6, 55 |
| Tratamento endodôntico birradicular | 85200140 | 4, 57 |
| Tratamento endodôntico multirradicular | 85200158 | 5, 56 |
| Retratamento endodôntico unirradicular | 85200115 | 3, 51 |
| Retratamento endodôntico birradicular | 85200093 | 1, 53 |
| Retratamento endodôntico multirradicular | 85200107 | 2, 52 |
| Remoção de núcleo intrarradicular | 85200077 | 114, 50 |
| Remoção de material obturador intracanal para retratamento | 85200069 | 146 |
| Curativo de demora em endodontia | 85100056 | 136 |
| Tratamento de perfuração radicular | — | 54 |
| Apicectomia de dente anterior | — | 48 |
| Apicectomia de dente posterior | — | 49 |
| Clareamento de dente desvitalizado (por sessão) | 85200018 | 119, 133 |

### Periodontia (13)

| Procedimento | TUSS | Legado (id) |
|---|---|---|
| Raspagem supragengival | 85300047 | 148 |
| Raspagem subgengival (por segmento) | 85300039 | 24, 65 |
| Raspagem e alisamento radicular a campo aberto (por segmento) | — | 64 |
| Tratamento de periodontite moderada | 90015134 | 21 |
| Tratamento de periodontite avançada (mecânico e químico) | 90015150 | 22 |
| Terapia periodontal completa | — | 66 |
| Manutenção periodontal | 90015169 | 23, 121, 68 |
| Tratamento de pericoronarite | 85300080 | 149 |
| Gengivectomia (por dente) | 82000921 | 18 |
| Gengivectomia (por segmento) | — | 63 |
| Aumento de coroa clínica | 82000212 | 14, 60 |
| Enxerto gengival livre | 82000662 | 15, 70 |
| Enxerto de tecido conjuntivo | — | 69 |

### Cirurgia (12)

| Procedimento | TUSS | Legado (id) |
|---|---|---|
| Exodontia simples de dente permanente | 82000875 | 17, 62 |
| Exodontia simples de dente decíduo | 83000089 | 19 |
| Exodontia a retalho | 82000816 | 16 |
| Exodontia de terceiro molar | — | 61 |
| Remoção de dente incluso ou impactado | 82001286 | 117, 142 |
| Odontossecção | 82001073 | 129 |
| Alveoloplastia | 82000034 | 141 |
| Tratamento de alveolite | 82001650 | 143 |
| Cirurgia odontológica a retalho | — | 137 |
| Cirurgia odontológica com aplicação de aloenxerto | 82000344 | 138 |
| Acompanhamento de tratamento cirúrgico em odontologia | 82000026 | 140 |
| Controle pós-operatório em odontologia | 82000506 | 130 |

### Prótese (30)

| Procedimento | TUSS | Legado (id) |
|---|---|---|
| Coroa provisória sem pino | 85400084 | 7 |
| Coroa provisória com preparo protético | — | 74 |
| Reembasamento de coroa provisória | 85400475 | 13 |
| Provisório para restauração metálica fundida | 85400459 | 11 |
| Coroa total em cerômero | 85400114 | 8 |
| Coroa total metálica | 85400149 | 9 |
| Coroa metalocerâmica | — | 73 |
| Coroa de porcelana sem metal | 85400106 | 152 |
| Coroa em zircônia ou dissilicato de lítio | — | 75 |
| Coroa de porcelana sobre implante | 85400122 | 153 |
| Prótese sobre implante em porcelana, com componente | — | 91 |
| Prótese sobre implante em porcelana, sem componente | — | 90 |
| Provisório sobre implante, com componente | — | 89 |
| Núcleo metálico fundido | 85400220 | 10, 80 |
| Pino de fibra de vidro | — | 83 |
| Núcleo em resina, provisório e coroa de porcelana | — | 96 |
| Núcleo em resina, provisório e onlay | — | 145 |
| Onlay de porcelana | — | 81 |
| Onlay em resina (técnica da matriz transparente) | — | 82 |
| Faceta de porcelana, com provisório e mock-up | — | 78 |
| Placa de mordida, com ajustes | — | 84 |
| Prótese parcial removível com grampos, bilateral | — | 85 |
| Prótese parcial removível provisória em acrílico | — | 86 |
| Prótese total caracterizada | — | 87 |
| Prótese total imediata | — | 88 |
| Prótese protocolo inferior em acrílico sobre 4 implantes | — | 41 |
| Recimentação de trabalho protético | 85400467 | 12, 92 |
| Remoção de prótese fixa | — | 93 |
| Ajuste oclusal por desgaste seletivo | 85400025 | 33, 150 |
| Modelos de gesso para planejamento | — | 144 |

### Implantodontia (3)

| Procedimento | TUSS | Legado (id) |
|---|---|---|
| Implante osseointegrado | — | 59 |
| Enxerto ósseo | — | 58 |
| Levantamento de seio maxilar com enxerto | — | 151 |

### Ortodontia (16)

| Procedimento | TUSS | Legado (id) |
|---|---|---|
| Montagem de aparelho fixo metálico | — | 20 |
| Montagem de aparelho fixo cerâmico | — | 104 |
| Montagem de aparelho autoligado metálico | — | 109 |
| Montagem de aparelho autoligado cerâmico | — | 120 |
| Manutenção mensal de aparelho ortodôntico | — | 105 |
| Colagem de bráquete em dentes indicados | — | 113 |
| Remoção de aparelho e contenções | — | 106 |
| Contenção ortodôntica | — | 112 |
| Ativação de contenção | — | 115 |
| Tratamento ortopédico funcional (Haas, máscara facial e outros) | — | 79 |
| Manutenção de máscara facial | — | 110 |
| Alinhadores – pacote com 3 placas superiores e inferiores | — | 107 |
| Alinhador – placa unitária | — | 108 |
| Tratamento completo com alinhadores transparentes | — | 161 |
| Mini-implante ortodôntico | — | 111 |
| Tracionamento dentário | — | 67 |

### Estética orofacial (4)

| Procedimento | TUSS | Legado (id) |
|---|---|---|
| Avaliação em estética orofacial | — | 154 |
| Toxina botulínica – testa e região dos olhos | — | 102 |
| Toxina botulínica – sorriso gengival | — | 103 |
| Ácido desoxicólico na papada (por sessão) | — | 116 |

### Laser (1)

| Procedimento | TUSS | Legado (id) |
|---|---|---|
| Laserterapia (por sessão) | — | 118 |
## O que ficou de fora

| Id | Nome no legado | Grupo no legado | Motivo |
|---|---|---|---|
| 97 | Desconto | Desconto | Desconto vira campo do plano (RN-CAT-008) |
| 98 | Desconto | Desconto | Desconto vira campo do plano (RN-CAT-008) |
| 122 | Consulta odontológica (falta) | Consulta odontológica inicial | Cobrança de falta, não é procedimento |
| 134 | Avaliação/Estética | Estética | Grupo Estética (não odontológico) |
| 147 | Lifth Facial | Estética | Grupo Estética (não odontológico) |
| 155 | Limpeza de Pele | Estética | Grupo Estética (não odontológico) |
| 156 | Sobrancelha | Estética | Grupo Estética (não odontológico) |
| 157 | Massagem Modeladora | Estética | Grupo Estética (não odontológico) |
| 158 | Massagem Relaxante | Estética | Grupo Estética (não odontológico) |
| 159 | Massagem Pós-operatório (Drenagem Linfática) | Estética | Grupo Estética (não odontológico) |
| 160 | Tratamento Manthus - (sessão) | Estética | Grupo Estética (não odontológico) |

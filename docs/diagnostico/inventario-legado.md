# Inventário do legado

> Sistema analisado: `~/Documentos/projetos/odontoapp/adminapp`
> Data da análise: 2026-12-09
> Histórico do git: primeiro commit em 2023-01-23; última mudança relevante em jan/2025.

## 1. Stack e versões

| Componente | Versão no legado | Situação |
|---|---|---|
| PHP | `^7.2.5` | Fora de suporte desde 2020 |
| Laravel | 7.x (houve tentativa de subir para 8, revertida: commit "voltando para versao 7") | Fora de suporte desde 2021 |
| Banco | MySQL (`DB_CONNECTION=mysql`), SQL específico de MySQL (`DATE_FORMAT`, `TIMESTAMPDIFF`, `current_date()`) | Precisa ser portado para PostgreSQL |
| Front | Blade + jQuery + Bootstrap 4 (tema "Apex"), Laravel Mix 5, Vue 2 instalado e não usado | Lógica de tela espalhada em `public/js/*.js` e em `@php` dentro das views |
| Autenticação | Sessão Laravel (`laravel/ui` 2), reCAPTCHA v2 fora do ambiente local | `tymon/jwt-auth` instalado e não usado |
| Token de anamnese | `firebase/php-jwt` (HS256) com segredo fixo no código | Ver [problemas conhecidos](problemas-conhecidos.md) |
| PDF | `barryvdh/laravel-dompdf` 2 | Receitas/atestados (A5) e relatórios |
| Auditoria | `spatie/laravel-activitylog` 3 (`LogsActivity` em quase todos os models) | Tabela `activity_log` |
| E-mail | SMTP SendGrid | Só usado para enviar erros ao desenvolvedor e reset de senha |
| Arquivos | Disco local em `public/files/exams/{clinica}/{paciente}/` | Acessíveis publicamente pela URL |
| Fila / cache | `sync` / `file` | Nada assíncrono |
| Testes | Só os `ExampleTest` padrão | Cobertura zero |
| Integrações externas no navegador | ViaCEP (busca de endereço pelo CEP), link `web.whatsapp.com/send` para o celular do paciente | Nenhuma integração no servidor além do reCAPTCHA |

## 2. Tamanho

| Item | Quantidade |
|---|---|
| Linhas de PHP de aplicação (`app/`) | ~5.000 |
| Controllers de negócio (`app/Http/Controllers/app`) | 12 |
| Models Eloquent | 22 |
| "Services" de domínio (`app/Domain/Services`) | 7, todos estáticos e acoplados a `Auth`/`Session`/`DB` |
| Migrations | 73 (algumas com carga de dados: procedimentos, feriados 2024–2025, modelos de evolução, papéis, usuário inicial) |
| Views Blade | ~110 |
| JS próprio | ~1.100 linhas (`plan_form.js`, `schedule_form.js`, `customer_form.js`…) |

## 3. Tentativa anterior de DDD

Existe uma pasta `app/Domain/` com `Entities/ScheduleEntity.php` (getters/setters), `Customer/Entities/Customer.php` (vazia) e `Services/*` estáticos. Ela não chegou a separar domínio de infraestrutura: os services usam `Auth::user()`, `Session`, `DB::table` e models Eloquent diretamente. **Nada dessa pasta será reaproveitado como código**; só serviu de fonte para as regras.

## 4. Como o código está organizado (resumo)

- **Multi-clínica por coluna `dealer_id`** em quase todas as tabelas ("dealer" = clínica). O filtro é feito à mão em cada consulta, e várias consultas esquecem dele (ver [problemas conhecidos](problemas-conhecidos.md)).
- **Regras de negócio nos controllers** (`PlanController` com 575 linhas é o maior), nas views (`@php` em `schedule/index.blade.php`, geração do token de anamnese em `customer/anamnesis.blade.php`) e no JS (cálculo de parcelas em `plan_form.js`).
- **Estados como inteiros mágicos** (`schedule.status` 0–4, `schedule.type` 0–2 gravado como string, `users.type` 1/2/9, `plans.payment_type` 1–9, `customers.marital_status` 1/2).
- **Dinheiro em `float(10,2)`** (`plans.value_plan`, `installments.value_installment`, `plan_procedures.value`, `procedures.value`).
- **Datas sem fuso** (`timestamp`/`date` do MySQL); formato `dd/mm/aaaa` convertido à mão por `UtilsService::parseDate`.
- **Exclusão lógica** (`SoftDeletes`) em quase tudo, com `deleted_by` preenchido por `BaseModel::delete()`.
- **Rotas de exclusão por GET** (`/customer/delete/{id}`, `/plans/delete/{id}`…).
- **Importação de outro sistema**: colunas `id_cliniart` em `customers`, `evolutions`, `plans` e `customer_exams` indicam migração do sistema "Cliniart".

## 5. Dados de referência carregados por migration

| Dado | Onde | Observação |
|---|---|---|
| Estados e cidades do Brasil | `states`, `cities` | Curitiba (id 9576) aparece primeiro quando a UF é PR, fixo no código |
| Feriados 2024 e 2025 | `holidays` | 18 nacionais e 10 municipais, sem vínculo com clínica ou cidade; nada para 2026 em diante |
| Tabela de procedimentos | `procedures` | ~160 procedimentos com grupo (Endodontia, Prótese, Cirurgia…) |
| Modelos de evolução | `category_base_evolutions`, `base_evolutions` | Categorias: Cirurgia, Clínica geral e Prevenção, Consulta odontológica inicial, Dentística, Endodontia, etc. |
| Papéis (permissões) | `roles` | 11 papéis, ver [PRD-001](../prd/PRD-001-identidade-e-acesso.md) |
| Usuário "Sistema" | `users` | Admin da clínica 1, criado por migration |

## 6. Funcionalidades encontradas (mapa de telas)

| Menu | Funcionalidade | Controller |
|---|---|---|
| Home | Painel com indicadores do dia e financeiros | `HomeController` |
| Pacientes | Cadastro, lista, busca, ficha com abas (Evoluções, Exames, Planos, Histórico, Dados básicos, Receitas, Anamnese, Agendamentos) | `CustomerController` |
| Agenda | Uma agenda semanal por dentista, novo agendamento/compromisso/bloqueio, remarcar, mudar status, observação | `ScheduleController` |
| Planos | Lista com filtros, criar/editar plano, procedimentos, parcelas, registrar pagamentos | `PlanController` |
| Relatórios | Inadimplentes, aniversariantes, pacientes para retorno, pacientes atendidos (PDF) | `ReportController` |
| Configurações | Usuários, procedimentos, grupos de procedimentos, modelos de receita, exames, configuração de horários da agenda | `UserController`, `ProcedureController`, `GroupController`, `PrescriptionController`, `ExamController`, `ScheduleController@config` |
| Público | Formulário de anamnese preenchido pelo paciente via link | `CustomerController@sendanamnesis` |

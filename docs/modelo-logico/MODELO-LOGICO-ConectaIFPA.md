# Modelo lógico do ConectaIFPA

**Documento:** tabelas, chaves e dicionário do núcleo persistido  
**Data:** 28 de dezembro de 2026  
**Fonte:** migrations aplicadas e o esquema resultante  
**Complemento:** o modelo conceitual em `docs/diagramas-tcc/diagramas-e-analises.md`

O modelo conceitual mostra as entidades e as cardinalidades. Este texto desce ao banco: nome da tabela, chave primária, chave estrangeira e as colunas que a regra de negócio usa. Tipos abaixo seguem o esquema lógico. Em produção o banco é PostgreSQL; a suíte de testes recria o mesmo conjunto de migrations em SQLite.

Tabelas de infraestrutura do Laravel (`cache`, `jobs`, `sessions`, `password_reset_tokens`, `personal_access_tokens`, `migrations`) ficam de fora do dicionário de negócio. `sessions` entra só na nota de privacidade, porque guarda IP e agente do navegador.

---

## 1. Visão das ligações

```
users 1───N events
users N───N events          via event_user
users N───N events          via event_organizers
events 1───N works
works  1───N work_authors
works  1───N work_reviewers
works  1───N reviews
works  1───N work_versions
works  1───0..1 work_presentations
events 1───N activities
activities 1───N activities     (subatividade)
events 1───N event_guests
activities N───N event_guests   via activity_event_guest
users 1───N presenca_evento     único por (user_id, event_id)
users 1───N presenca_atividade  único por (user_id, activity_id)
events 1───N certificados
```

---

## 2. Conta e evento

### `users`

Conta de acesso.

| Coluna | Papel |
| --- | --- |
| `id` | PK |
| `name`, `email`, `password` | Identificação e autenticação; `email` é único |
| `email_verified_at` | Confirmação de e-mail |
| `role` | `participant`, `coordinator`; papéis antigos `reviewer`, `guest` e `organizer` ainda podem existir em conta legada |
| `participant_profile`, `ifpa_bond`, `matricula`, `curso`, `institution`, `is_external_participant` | Perfil de participação |
| `created_by_user_id` | FK para `users.id`, coordenador que criou a conta; `ON DELETE SET NULL` |
| `two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at` | 2FA |

`matricula` não é única.

### `events`

Evento publicado. Não há coluna de status. A fase sai das datas, das vagas e de `finalized_at`.

| Coluna | Papel |
| --- | --- |
| `id` | PK |
| `user_id` | FK para `users.id`, dono; `ON DELETE CASCADE` |
| `title`, `category`, `modality`, `description`, `image` | Identificação e vitrine |
| `capacity`, `internal_capacity`, `external_capacity` | Vagas totais e por público |
| `start_date`, `end_date`, `start_time`, `end_time`, `datetime_registration` | Calendário e prazo de inscrição |
| `accepts_submissions`, `submission_deadline_at`, `review_deadline_at` | Janela científica |
| `reviewers_min_per_work`, `reviewers_max_per_work`, `coordinator_is_reviewer` | Avaliação |
| `finalized_at` | Encerramento confirmado |
| `annals_kind`, `annals_file_name`, `annals_storage_path`, `annals_uploaded_at` | PDF de anais ou e-book |
| `certificate_total_hours`, `certificate_reviewer_hours`, `certificate_guest_hours`, `certificate_organization_hours` | Cargas horárias |
| `certificate_reviewer_enabled`, `certificate_guest_enabled`, `certificate_organization_enabled`, `certificate_coauthor_enabled` | Tipos opcionais |
| `certificate_template_path`, `certificate_texts`, `certificate_layout` | Modelo visual |
| `natureza`, `abrangencia`, `periodicidade`, `edicao`, `acesso` | Classificação do evento |
| `campus`, `building`, `venue`, `address` | Local; o campus Belém é fixo na aplicação |
| `coordinator_name`, `coordinator_email`, `coordinator_phone` | Contato gravado no evento |

### `event_user`

Inscrição. Colunas: `event_id`, `user_id`, `created_at`, `updated_at`. As duas FKs apontam para `events` e `users`. Nesta reconstrução do esquema, a tabela não declara índice único em `(event_id, user_id)`. A aplicação impede inscrição repetida em `EventController::joinEvent`, dentro de transação com bloqueio do evento.

### `event_organizers`

Quem gere o evento além do dono.

| Coluna | Papel |
| --- | --- |
| `id` | PK |
| `event_id` | FK `events`, `ON DELETE CASCADE` |
| `user_id` | FK `users`, `ON DELETE CASCADE` |

Único em `(event_id, user_id)`.

---

## 3. Trabalho científico

### `works`

| Coluna | Papel |
| --- | --- |
| `id` | PK |
| `event_id` | FK `events`, `ON DELETE CASCADE` |
| `submitter_user_id` | FK `users`, `ON DELETE CASCADE` |
| `title`, `abstract`, `work_type`, `file_path` | Submissão; título e resumo aceitam nulo |
| `status` | Situação gravada; padrão `submitted` |
| `final_score`, `final_score_is_manual` | Nota final |
| `decision_at`, `decision_by`, `author_feedback` | Decisão da coordenação |
| `correction_requested_at`, `correction_deadline_at`, `correction_submitted_at`, `correction_status` | Rodada de correção |
| `final_version_file_path`, `final_version_validated_at`, `final_version_validated_by`, `final_version_source` | Versão oficial |
| `certificate_presentation_title` | Título usado no certificado |
| `deleted_at` | Exclusão lógica |

Colunas antigas de anais por trabalho (`published_in_annals_at`, `annals_url`, `annals_note`) permanecem no banco. A publicação atual é o PDF do evento.

### `work_authors`

| Coluna | Papel |
| --- | --- |
| `id` | PK |
| `work_id` | FK `works`, `ON DELETE CASCADE` |
| `user_id` | FK `users`, opcional; `ON DELETE SET NULL` |
| `author_name`, `author_email`, `institution` | Autor mesmo sem conta |
| `is_main_author`, `author_order` | Autor principal e ordem |

### `work_reviewers`

Designação. Único em `(work_id, reviewer_user_id)`.

| Coluna | Papel |
| --- | --- |
| `work_id`, `reviewer_user_id` | Trabalho e conta designada |
| `assigned_by`, `assigned_at`, `status` | Quem designou e situação |
| `prior_evaluation_score` | Nota anterior, quando houver reavaliação |

### `reviews`

Parecer. Único em `(work_id, reviewer_user_id)`.

| Coluna | Papel |
| --- | --- |
| `score` | Nota de 0 a 10 |
| `recommendation` | Aceitar, aceitar com correções ou reprovar |
| `comment_to_author`, `general_comment` | Texto do parecer |
| `feedback_file_path`, `refined_correction_file_path` | Arquivos de retorno |
| `submitted_at` | Envio |
| `is_blind` | Padrão verdadeiro |

### `work_versions`

Histórico do arquivo. Único em `(work_id, version_number)`.

### `work_presentations`

No máximo uma apresentação por trabalho (`work_id` único).

| Coluna | Papel |
| --- | --- |
| `scheduled_start`, `scheduled_end`, `location`, `presentation_type` | Agenda |
| `event_session_id` | FK opcional para `event_sessions` |
| `attendance_status` | Comparecimento |

### `event_sessions`

Sessão de apresentação do evento: título, data, horário, local e modalidade.

### `event_work_types`

Tipos aceitos pelo evento. PK composta `(event_id, work_type)`.

### Critérios de avaliação

`review_criteria`, `event_review_criteria` e `review_scores` continuam no banco. O envio atual do parecer grava nota única em `reviews.score` e não depende dessas tabelas.

---

## 4. Programação, presença e certificado

### `activities`

| Coluna | Papel |
| --- | --- |
| `event_id` | FK `events` |
| `parent_activity_id` | Subatividade; FK para `activities`, `ON DELETE SET NULL` |
| `title`, `type`, `start_at`, `end_at`, `location`, `capacity` | Programação |
| `workload_hours` | Carga do certificado da atividade raiz |
| `speakers`, `guest_id` | Apoio legado; o vínculo atual de convidado está em `activity_event_guest` |

### `event_guests`

| Coluna | Papel |
| --- | --- |
| `event_id` | FK `events` |
| `user_id` | Conta opcional |
| `name`, `email`, `role`, `role_type` | Nome, contato e função |

### `activity_event_guest`

Liga atividade e convidado. Único em `(activity_id, event_guest_id)`.

### `presenca_evento`

Um registro por pessoa e evento. `presente` resume a presença. `presente_presencial` e `presente_online` distinguem o canal no evento híbrido. `marcado_por` aponta quem marcou.

### `presenca_atividade`

Um registro por pessoa e atividade. Único em `(user_id, activity_id)`.

### `certificados`

| Coluna | Papel |
| --- | --- |
| `id` | PK |
| `user_id` | Titular, quando há conta; pode ser nulo |
| `recipient_name`, `recipient_role` | Nome e função quando não há conta |
| `tipo` | `participacao`, `atividade`, `apresentacao`, `avaliador`, `convidado`, `organizacao`, `coautor` |
| `event_id` | FK `events`, `ON DELETE CASCADE` |
| `activity_id`, `work_id`, `event_guest_id`, `work_author_id` | Vínculo conforme o tipo; `ON DELETE SET NULL` |
| `arquivo_pdf` | Caminho do PDF |
| `codigo_validacao` | Código público, único |
| `conteudo_hash` | Impressão digital do conteúdo |
| `data_emissao` | Emissão |
| `emitido_manualmente` | Distingue lote e geração manual |

### `assinaturas` e `assinatura_event`

Cadastro de assinatura e ligação N:N com o evento. O fluxo atual de certificado usa o modelo visual enviado pelo coordenador; essas tabelas permanecem no esquema.

---

## 5. Comunicação e avaliação do evento

| Tabela | Conteúdo | Ligação |
| --- | --- | --- |
| `event_documents` | Anexo público: título, arquivo, ordem | `event_id`, `uploaded_by_user_id` |
| `event_news` | Novidade: título e texto | `event_id` |
| `event_sponsors` | Patrocinador: nome e site | `event_id` |
| `event_satisfaction_responses` | Notas de organização, conteúdo, ambiente e geral, mais comentário | Único em `(event_id, user_id)` |

A pesquisa grava `user_id`. A tela de resultado da coordenação não mostra o nome.

---

## 6. Integridade que o banco garante

| Regra | Onde |
| --- | --- |
| E-mail da conta é único | `users.email` |
| Código de certificado é único | `certificados.codigo_validacao` |
| Uma inscrição de presença por pessoa e evento | `presenca_evento (user_id, event_id)` |
| Uma presença por pessoa e atividade | `presenca_atividade (user_id, activity_id)` |
| Um parecer por avaliador e trabalho | `reviews (work_id, reviewer_user_id)` |
| Uma designação por avaliador e trabalho | `work_reviewers (work_id, reviewer_user_id)` |
| Uma apresentação por trabalho | `work_presentations.work_id` |
| Uma resposta de pesquisa por pessoa e evento | `event_satisfaction_responses (event_id, user_id)` |
| Um organizador não se repete no mesmo evento | `event_organizers (event_id, user_id)` |
| Apagar o evento apaga trabalhos, presença, certificados e programação ligados | `ON DELETE CASCADE` nas FKs desses filhos |

---

## 7. Integridade que a aplicação garante

| Regra | Onde |
| --- | --- |
| A mesma pessoa não se inscreve duas vezes no mesmo evento | `joinEvent`, com transação |
| Dono do evento não se inscreve como participante | `joinEvent` |
| Matrícula pode repetir entre contas | Restrição de unicidade removida em 10 de dezembro de 2026 |
| Fase do evento | Cálculo a partir de datas, vagas e `finalized_at` |
| Emissão em lote só com evento finalizado | Tela e serviço de certificado |
| Arquivo fica no Storage; o banco guarda o caminho | Colunas `file_path`, `arquivo_pdf`, `annals_storage_path`, `certificate_template_path` |

---

## 8. Conclusão

O núcleo lógico cabe em quatro grupos: conta e evento, trabalho científico, presença e certificado, e comunicação do evento. As chaves estrangeiras e os únicos de presença, parecer, designação e código de validação sustentam as regras da análise funcional.

Dois pontos merecem nota no TCC. A inscrição repetida é barrada pela aplicação, não por índice único em `event_user`. Tabelas de critério de avaliação e de anais por trabalho continuam no banco depois da mudança de fluxo; o sistema atual não as usa no envio do parecer nem na publicação dos anais.

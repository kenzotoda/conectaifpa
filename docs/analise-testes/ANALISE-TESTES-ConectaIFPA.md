# Análise de testes do ConectaIFPA

**Documento:** validação automatizada do sistema atual  
**Última execução:** 30 de dezembro de 2026  
**Comando:** `php artisan test`  
**Ambiente da suíte:** `APP_ENV=testing`, banco SQLite em memória, e-mail em array, fila síncrona  
**Fonte:** `phpunit.xml`, classes em `tests/` e o resultado da execução nesta data

Esta análise registra o que a suíte automatizada cobre hoje. Ela complementa a análise funcional, que descreve regras a partir do código, e não substitui um teste nas telas com o banco de uso real.

---

## 1. Como a suíte funciona

`php artisan test` sobe o PHPUnit. O arquivo `phpunit.xml` troca o ambiente para teste **antes** da aplicação ler o `.env` do Laragon.

| O que o `.env` local usa | O que o teste usa |
| --- | --- |
| `APP_ENV=local` | `APP_ENV=testing` |
| MySQL do Laragon, banco `ifpa_events` | SQLite em memória (`:memory:`) |
| E-mail real ou o mailer do `.env` | `MAIL_MAILER=array` (não envia mensagem) |
| Fila conforme o `.env` | `QUEUE_CONNECTION=sync` (executa na hora) |
| Sessão no banco | `SESSION_DRIVER=array` |

O banco `ifpa_events` do Laragon **não entra** nessa execução. Cada teste que usa `RefreshDatabase` cria as tabelas do zero no SQLite, grava só os dados daquele caso e descarta tudo no fim. Evento, inscrição e certificado de desenvolvimento permanecem intactos.

Há dois tipos de teste:

- **Unidade.** Confere uma regra isolada, muitas vezes sem gravar no banco. Exemplo: o calendário do evento só começa quando data e hora estão completas.
- **Funcionalidade.** Simula um pedido HTTP: abre `/login`, envia o formulário, confere o redirecionamento, a sessão e a linha gravada. Exemplo: senha errada mantém a pessoa fora da conta.

O ciclo de um teste de login é este:

1. A suíte cria o banco vazio em memória e aplica as migrations.
2. A fábrica cria um usuário fictício.
3. O teste envia `POST /login` com e-mail e senha.
4. As asserções conferem se a sessão autenticou e se o destino é o painel.
5. O banco em memória some. O MySQL do Laragon não foi aberto.

A suíte serve para repetir, em segundos, as regras que não podem quebrar quando o código muda: cadastro, permissão, vaga, parecer, certificado. Ela **não** abre o navegador, **não** clica na tela e **não** prova o visual. Também não usa o PostgreSQL de produção citado no resumo técnico. Diferença de comportamento entre SQLite, MySQL local e Postgres de produção fica fora desta evidência.

---

## 2. Resultado da execução

| Resultado | 28/12/2026 | 30/12/2026 |
| --- | --- | --- |
| Testes executados | 157 | 157 |
| Passaram | 149 | 151 |
| Falharam | 2 | 0 |
| Pulados | 6 | 6 |
| Asserções | 1.046 | 1.049 |
| Duração | 28,64 s | 48,94 s |

Os 6 testes pulados pertencem a recursos desligados no Jetstream: tokens de API e exclusão da própria conta. Um deles também confirma que o cadastro público está ligado.

A suíte é de unidade e de funcionalidade HTTP. Não há teste de navegador, de carga nem de acessibilidade automatizada.

---

## 3. O que a suíte cobre

| Área | Classes | O que fica comprovado |
| --- | --- | --- |
| Página inicial | `ExampleTest` | `GET /` responde 200 com o banco de teste migrado |
| Cadastro e perfis | `RegistrationTest` | Tela de cadastro, criação de participante, matrícula de 1 a 20 dígitos, recusa de matrícula vazia ou longa, curso fora da lista, perfis sem matrícula |
| Entrada e conta | `AuthenticationTest`, `EmailVerificationTest`, `PasswordResetTest`, `PasswordConfirmationTest`, `UpdatePasswordTest`, `ProfileInformationTest`, `TwoFactorAuthenticationSettingsTest`, `BrowserSessionsTest` | Login, senha inválida, “lembrar-me”, confirmação de e-mail, recuperação e troca de senha, perfil, 2FA e encerramento de outras sessões |
| Papéis e designação | `LinkedAccountTest` | Coordenador cria só coordenador; cadastro público não cria convidado; organizador gere só o evento designado; participante pode ser organizador daquele evento |
| Inscrição e vagas | `EventAudienceCapacityTest`, `EventClassificationTest` | Cota interna e externa, recusa de limite abaixo dos inscritos, evento finalizado sem remoção, exportação da lista, classificação do evento |
| Calendário | `EventScheduleTest` | Início e fim do evento, prazo de inscrição, chave local que solta prazos e vagas, e a mesma chave ignorada fora do ambiente local |
| Trabalho e parecer | `ReviewWindowTest`, `RepeatedWorkSubmissionTest`, `WorkStatusLabelTest` | Prazo de avaliação, distribuição de avaliadores, autoavaliação do coordenador, correção, coautor, exportação de trabalhos, status antigo de anais exibido como apresentado |
| Anais | `EventAnnalsPublicationTest`, `AbntFollowupTest` | Publicação só depois de finalizar; visitante baixa o PDF publicado; a página antiga de anais da coordenação não existe mais |
| Presença e certificado | `CertificateDocumentTest`, `OptionalCertificateTest`, `ManualCertificateTest`, `AbntFollowupTest` | Modelo obrigatório, PDF e página pública, tipos opcionais, geração manual, presença híbrida, código de validação mantido na regravação |
| E-mail | `EventMailTest`, `AbntFollowupTest` | Aviso de cadastro, submissão, designação, decisão, agenda e certificado; ritmo compartilhado da fila |
| Pesquisa | `SatisfactionSurveyTest` | Abre só com o evento encerrado; participante inscrito responde uma vez; coordenação vê médias sem nomes; quem está fora do evento não responde |
| Patrocínio | `EventSponsorTest` | Dono inclui e remove; página pública lista; site precisa ser HTTP; outro coordenador e participante recebem 403; evento finalizado recusa alteração |
| Segurança HTTP | `SecurityHeadersTest` | Cabeçalhos `nosniff`, `SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy` e CSP em modo relatório |

---

## 4. Relação com os fluxos da análise funcional

| Fluxo | Cobertura automatizada | Observação |
| --- | --- | --- |
| FL01 Cadastro | Alta | Perfis, matrícula e recusas principais estão na suíte |
| FL02 Entrada | Alta | Login, verificação de e-mail, senha e 2FA |
| FL03 Criação do evento | Parcial | Classificação, cotas e prazo de avaliação; o assistente completo não é percorrido tela a tela |
| FL04 Vida do evento | Parcial | Calendário e finalização aparecem em vários testes; a fase calculada não tem uma classe só para si |
| FL05 Inscrição | Alta | Cota, lotação, evento finalizado e exportação |
| FL06 Trabalho | Alta | Janela, distribuição, parecer direto, correção e coautoria |
| FL07 Anais | Alta | Bloqueio antes de finalizar e download público depois |
| FL08 Presença e certificado | Alta | Lote, manual, tipos, modelo, presença e e-mail da primeira emissão |
| FL09 Validação do certificado | Parcial | O PDF e a página pública repetem código e QR; a digitação do código na tela de consulta não tem um teste próprio nesta suíte |

---

## 5. Ajustes feitos em 30 de dezembro de 2026

Na execução de 28 de dezembro havia duas falhas. As duas eram do teste, não de uma regra de negócio aberta.

**Patrocínio.** O teste esperava que outro coordenador fosse redirecionado para `/dashboard`. O middleware `managesEvent` responde 403. O teste passou a esperar 403, o mesmo código já exigido do participante.

**Página inicial.** `ExampleTest` abria `GET /` sem `RefreshDatabase`. A vitrine consulta `events`, a tabela não existia no SQLite vazio e a resposta era 500. O teste passou a migrar o banco de teste, como os demais testes de funcionalidade.

---

## 6. Testes pulados

| Teste | Motivo |
| --- | --- |
| Permissões, criação e exclusão de token de API | O suporte a API do Jetstream está desligado |
| Exclusão da própria conta | A exclusão de conta do Jetstream está desligada |
| Tela de cadastro com suporte desligado | O cadastro público está ligado |

Esses pulos descrevem a configuração atual. A exclusão da conta pelo próprio titular não faz parte do produto ligado.

---

## 7. Limites desta validação

A suíte usa SQLite em memória. O Laragon local usa MySQL `ifpa_events`. A produção citada no resumo técnico usa PostgreSQL no Supabase. Diferença de tipo, índice ou transação entre esses bancos não aparece nesta execução.

O e-mail da suíte não sai para o Resend. O teste confere se a notificação foi disparada, não se a mensagem chegou à caixa da pessoa.

Não houve, nesta data, nova sessão de telas no Laragon nem em produção, nem medição de tempo de resposta, nem avaliação com usuários. Os achados do teste caixa-preta de 12 de agosto de 2026 continuam sendo o registro daquela etapa.

Acessibilidade (tamanho de fonte, alto contraste e VLibras) está na interface e não tem teste automatizado.

Ainda falta um teste próprio da consulta pública do código em `/validar-certificado`.

---

## 8. Conclusão

Em 30 de dezembro de 2026, a suíte automatizada cobre o ciclo atual do ConectaIFPA: conta, inscrição, trabalho, parecer, anais, presença, certificado, e-mail e pesquisa. Os 151 testes ativos passaram. Os 6 pulados correspondem a recurso desligado.

Essa suíte é a verificação repetível do código. Ela roda fora do banco do Laragon. A validação com o uso real do campus continua dependendo de um passeio nas telas e da pesquisa de satisfação dos eventos já realizados.

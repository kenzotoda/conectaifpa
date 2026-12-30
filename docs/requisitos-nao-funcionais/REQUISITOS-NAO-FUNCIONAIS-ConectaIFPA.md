# Requisitos não funcionais do ConectaIFPA

**Documento:** qualidade, segurança e dados pessoais do sistema atual  
**Data:** 28 de dezembro de 2026  
**Fonte:** código, configuração, middlewares e a suíte de testes executada nesta data  
**Organização:** características da ISO/IEC 25010 que o produto realmente trata

A análise funcional lista o que o sistema faz. Este texto lista como ele deve se comportar: acesso, proteção, desempenho observável, usabilidade e dados pessoais. Cada requisito aponta a evidência no sistema. Onde a evidência é só o código, isso fica dito.

---

## 1. Adequação funcional

Os requisitos funcionais estão em `docs/analise-funcional/ANALISE-FUNCIONAL-ConectaIFPA.md` (F01 a F25) e nas regras RN01 a RN26. A suíte de 28 de dezembro cobre a maior parte desses fluxos. O detalhe está em `docs/analise-testes/ANALISE-TESTES-ConectaIFPA.md`.

| ID | Requisito | Evidência |
| --- | --- | --- |
| RNF01 | A regra de inscrição, trabalho, parecer, presença e certificado vale no servidor, não só na tela | Controllers, models e testes de funcionalidade |
| RNF02 | Recurso de outra pessoa responde 403 para quem não é titular, autor ou gestor daquele evento | `CertificateDownloadController`, `WorkController`, testes com `assertForbidden` |
| RNF03 | Evento finalizado trava edição, inscritos, novidades e patrocínio | Análise funcional RN11; `EventSponsorTest` e `EventAudienceCapacityTest` |

---

## 2. Segurança

| ID | Requisito | Como o sistema atende | Evidência |
| --- | --- | --- | --- |
| RNF04 | Senha gravada com hash | Cast `hashed` no model `User` | Código |
| RNF05 | Login limitado a 5 tentativas por minuto, pela combinação de e-mail e IP | `FortifyServiceProvider` | Código |
| RNF06 | Segundo fator limitado a 5 tentativas por minuto | `FortifyServiceProvider` | Código |
| RNF07 | Conta nova confirma o e-mail antes das telas internas | Middleware `EnsureVerifiedEmail` | Código e `EmailVerificationTest` |
| RNF08 | Login inválido não informa se o e-mail existe | Análise funcional RN08 | Código da análise funcional; a suíte cobre senha inválida |
| RNF09 | 2FA pode ser ativado, confirmado e desativado; códigos de recuperação podem ser gerados de novo | Fortify com confirmação de senha | `TwoFactorAuthenticationSettingsTest` |
| RNF10 | A pessoa encerra outras sessões do navegador | Jetstream | `BrowserSessionsTest` |
| RNF11 | Formulário de escrita exige sessão e token CSRF | Grupo `web` do Laravel | Análise funcional RN24 |
| RNF12 | Só coordenador cria evento, cria outro coordenador e abre a equipe | Middleware `isCoordinator` | Código e `LinkedAccountTest` |
| RNF13 | Só dono ou organizador gere aquele evento | Middleware `managesEvent`, resposta 403 | Código e `LinkedAccountTest` |
| RNF14 | Área de parecer exige papel de avaliador ou designação | Middleware `isReviewer` | Código |
| RNF15 | Download do PDF do certificado só para o titular ou para quem gere o evento | `CertificateDownloadController` | Código |
| RNF16 | Validação pública do certificado não exige login e compara o código sem espaço e sem diferença de maiúsculas | `CertificateVerificationController` e `Certificate::normalizeValidationInput` | Código e `CertificateDocumentTest` |
| RNF17 | Descrição do evento passa por HTML Purifier na gravação e na página pública | `EventController` e `events/show.blade.php` | Código |
| RNF18 | Resposta HTTP envia `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy` e `Permissions-Policy` | Middleware `SecurityHeaders` | `SecurityHeadersTest` |
| RNF19 | CSP existe em modo relatório, sem bloquear recurso | `Content-Security-Policy-Report-Only` | `SecurityHeadersTest` |
| RNF20 | Em produção, a aplicação força HTTPS | `AppServiceProvider` | Código |
| RNF21 | Upload aceita tipo e tamanho definidos | Trabalho até 10 MB (`pdf`, `doc`, `docx`, `odt`); anexo do evento até 15 MB; anais e modelo de certificado até 40 MB | Código dos controllers |
| RNF22 | Arquivo de trabalho e PDF de certificado ficam fora da vitrine pública | Buckets separados no Supabase; download autenticado | Resumo técnico e controller de download |

A CSP em modo relatório registra violação e ainda não bloqueia script ou quadro. Isso é um controle em calibração, não uma política já aplicada.

A chave `SUPABASE_SERVICE_ROLE_KEY` fica no servidor. O navegador não recebe essa chave.

---

## 3. Privacidade e dados pessoais

O ConectaIFPA trata dado pessoal de participante, coordenador, avaliador, convidado e autor de trabalho. Não há, no código atual, um encarregado nomeado nem um fluxo de pedido do titular além da edição do próprio perfil.

### 3.1 Dados gravados

| Dado | Onde | Para quê |
| --- | --- | --- |
| Nome, e-mail, senha, papel | `users` | Conta e autenticação |
| Perfil, matrícula, curso, campus, vínculo, instituição | `users` | Cota de vaga, certificado e identificação acadêmica |
| Segredo e códigos de 2FA | `users` | Segundo fator; o model oculta esses campos na serialização |
| Inscrição | `event_user` | Participação no evento |
| Trabalho, autores, arquivo, parecer | `works`, `work_authors`, `reviews` | Gestão científica |
| Presença | `presenca_evento`, `presenca_atividade` | Certificado |
| Certificado, código, PDF | `certificados` | Emissão e conferência pública |
| Resposta da pesquisa | `event_satisfaction_responses` | Avaliação do evento; a tela de resultado omite o nome |
| Sessão | `sessions` | Login; guarda IP e agente do navegador |
| Convidado | `event_guests` | Programação e certificado; pode existir sem conta |

A matrícula do discente não é única. Duas contas podem informar o mesmo número.

### 3.2 Quem vê o quê

| Informação | Visitante | Titular | Quem gere o evento |
| --- | --- | --- | --- |
| Vitrine, página do evento, anexo, anais publicados | Sim | Sim | Sim |
| Validação de certificado pelo código | Sim | Sim | Sim |
| Lista de inscritos e exportação | Não | Não | Sim |
| Arquivo do trabalho | Não | Autor e coautor, conforme a regra da tela | Sim; avaliador designado depois do prazo de submissão |
| PDF do certificado | Não, salvo a página pública de validação | Sim | Sim |
| Resultado da pesquisa com nomes | Não | Não | A coordenação vê médias e comentários, sem o nome |

A página pública de validação mostra dados do certificado a quem tiver o código. O código funciona como chave de conferência.

### 3.3 Requisitos de privacidade

| ID | Requisito | Situação em 28 de dezembro de 2026 |
| --- | --- | --- |
| RNF23 | Senha, token de sessão e segredo de 2FA não voltam na resposta da conta | Atendido: campos ocultos no model `User` |
| RNF24 | Resultado da pesquisa não exibe o nome de quem respondeu | Atendido e coberto por `SatisfactionSurveyTest` |
| RNF25 | Trabalho e certificado de terceiro permanecem inacessíveis | Atendido por 403 |
| RNF26 | Cadastro apresenta termo de uso e política de privacidade | Não atendido no produto ligado. Os arquivos `resources/markdown/terms.md` e `policy.md` ainda são o texto padrão do Jetstream, e o recurso `termsAndPrivacyPolicy` está desligado |
| RNF27 | Titular exclui a própria conta pela interface | Não atendido. A exclusão de conta do Jetstream está desligada; os testes correspondentes são pulados |
| RNF28 | Há texto institucional dizendo quais dados o campus coleta e por quê | Não encontrado nas telas nem em `docs` |

Para um sistema institucional com matrícula, e-mail e trabalho acadêmico, RNF26 e RNF28 são a lacuna mais visível desta análise. O tratamento técnico de acesso existe. O texto de privacidade para a pessoa ainda não.

---

## 4. Confiabilidade e disponibilidade

| ID | Requisito | Evidência |
| --- | --- | --- |
| RNF29 | Falha no envio de e-mail não desfaz inscrição, parecer, decisão ou certificado já gravados | Resumo técnico; fila e `EventMailer` |
| RNF30 | E-mail sai pela fila, no máximo 2 envios por segundo | `OutboundMailPace::PER_SECOND = 2` |
| RNF31 | Reemitir o mesmo certificado não duplica o registro; o código de validação permanece | `AbntFollowupTest` e fluxo de certificados |
| RNF32 | Geração em lote emite um PDF por requisição; o que já foi gravado permanece se a geração parar | `docs/fluxo-de-certificados.docx` |
| RNF33 | A aplicação publicada depende do Laravel Cloud, do PostgreSQL e do Storage do Supabase e da API do Resend | Diagrama de implantação |

Não há, neste repositório, medição de disponibilidade nem acordo de nível de serviço.

---

## 5. Eficiência de desempenho

| ID | Requisito | Situação |
| --- | --- | --- |
| RNF34 | Lista de trabalhos da coordenação pagina de 25 em 25 | Código: `WORK_LIST_PER_PAGE = 25` |
| RNF35 | Vitrine pública carrega mais eventos sob demanda | Rota `/events/load-more` |
| RNF36 | Geração de muitos certificados não concentra todos os PDFs numa única requisição | Fluxo de certificados |
| RNF37 | Tempo de resposta da vitrine, da inscrição e da emissão em lote fica medido | Sem medição nesta análise |

A suíte de testes não mede desempenho. Qualquer número de tempo no TCC precisaria de uma medição à parte, em produção ou em homologação.

---

## 6. Usabilidade e acessibilidade

| ID | Requisito | Evidência |
| --- | --- | --- |
| RNF38 | Interface em português | Telas e `.env.example` com `APP_LOCALE=pt_BR` |
| RNF39 | Layout comum com viewport para celular e computador | `newMain.blade.php` |
| RNF40 | A pessoa aumenta ou diminui a fonte e liga alto contraste | `partials/nav-a11y-toolbar.blade.php` |
| RNF41 | VLibras está no layout público, autenticado e de autenticação | `partials/vlibras.blade.php` |
| RNF42 | Mensagem de recusa de inscrição diz o motivo: finalizado, encerrado, já iniciado, prazo ou vaga | `EventController::joinEvent` |
| RNF43 | Há avaliação de usabilidade com usuários, com nota ou roteiro | Não realizada neste conjunto de documentos |

A barra de acessibilidade e o VLibras estão implementados. Não há teste automatizado nem ensaio com pessoas neste repositório.

---

## 7. Manutenibilidade e portabilidade

| ID | Requisito | Evidência |
| --- | --- | --- |
| RNF44 | Aplicação em MVC, com regra que não cabe no controller indo para serviço | `CertificateIssuer`, `EventMailer`, `WorkScoreService` |
| RNF45 | Esquema do banco versionado em migrations | 76 arquivos em `database/migrations` |
| RNF46 | Há suíte automatizada repetível | `php artisan test`; 151 testes passaram em 30 de dezembro de 2026 |
| RNF47 | Arquivos de produção não dependem do disco local da aplicação | Storage do Supabase, com disco público só como alternativa |
| RNF48 | A chave que ignora prazo e vaga só vale em ambiente local | `EventScheduleTest` |

---

## 8. Quadro-resumo para o TCC

| Característica ISO/IEC 25010 | Situação no ConectaIFPA |
| --- | --- |
| Adequação funcional | Coberta pela análise funcional e pela suíte |
| Segurança | Autenticação, autorização, CSRF, hash, 2FA, cabeçalhos e upload limitado; CSP ainda em modo relatório |
| Compatibilidade | Navegador HTTPS; VLibras e mapa como serviços externos |
| Usabilidade | Interface em português, acessibilidade básica; sem ensaio com usuários neste pacote |
| Confiabilidade | Gravação independente do e-mail; reemissão sem duplicar certificado |
| Eficiência | Paginação e emissão um a um; sem medição de tempo |
| Manutenibilidade | MVC, migrations e testes |
| Portabilidade | Produção em Laravel Cloud; testes em SQLite |

---

## 9. Conclusão

O ConectaIFPA já trata os requisitos não funcionais de um sistema web autenticado: sessão, papel, designação no evento, 403 em recurso alheio, confirmação de e-mail, 2FA, CSRF, limite de login, upload com tipo e tamanho, e cabeçalhos HTTP. A pesquisa de satisfação omite o nome na tela da coordenação.

As lacunas que o TCC precisa declarar com clareza são quatro. A política de privacidade e o termo de uso não estão publicados. A exclusão da própria conta está desligada. A CSP ainda não bloqueia. Não há medição de desempenho nem avaliação formal de usabilidade.

Segurança de acesso está implementada. Transparência sobre dados pessoais ainda depende de texto institucional e de uma decisão sobre exclusão de conta.

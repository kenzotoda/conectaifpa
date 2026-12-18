# Análise Funcional do Sistema ConectaIFPA

**Documento:** levantamento funcional do produto em uso  
**Data:** 15 de dezembro de 2026  
**Fonte:** rotas, models, controllers, serviços e menus da aplicação neste repositório  
**Ambiente de produção citado no projeto:** https://conectaifpa.laravel.cloud/

Esta versão substitui o relatório caixa-preta de 12 de agosto de 2026. Aquele teste descrevia outra etapa do sistema: perfil rotulado como Aluno, cadastro só de aluno interno ou externo, matrícula de 12 dígitos, conta de avaliador em `/register/reviewer`, parecer por critério, anais por trabalho com URL e certificado sem ação clara de emissão. Nada disso é o comportamento atual. Os achados daquele teste (P-01 a P-15, capturas e códigos HTTP) não foram repetidos e saíram deste arquivo para não ficarem como defeitos vigentes.

---

## 1. Visão geral

O ConectaIFPA é a aplicação web de gestão de eventos acadêmicos do Instituto Federal do Pará — Campus Belém. Um único produto cobre o que antes ficava em cartaz, planilha, e-mail e certificado manual:

1. **Divulgação e inscrição.** Vitrine pública, página do evento, anexos, atividades, novidades, patrocinadores e inscrição com prazo e vaga.
2. **Gestão científica.** Submissão de trabalho, designação de avaliadores, parecer, decisão da coordenação, correção, agenda da apresentação e publicação de anais ou e-book.
3. **Certificação.** Presença no evento, na atividade e na apresentação; PDF com código conferível por qualquer pessoa, sem login.

A interface é em português. Há barra de acessibilidade (tamanho de fonte e alto contraste) e VLibras.

---

## 2. Problema que o sistema resolve

| Problema | Como o sistema resolve |
| --- | --- |
| Eventos divulgados de forma dispersa | Vitrine única, com página por evento |
| Inscrições em planilha | O participante se inscreve; a coordenação lista, remove e exporta |
| Trabalhos recebidos por e-mail | Submissão na plataforma, com tipos e prazo definidos no evento |
| Avaliação sem rastreio | Designação, parecer com nota e recomendação, decisão registrada |
| Certificado manual e difícil de conferir | PDF gerado a partir da presença, com código público |
| Anais fora do sistema | Um PDF de anais ou de e-book, publicado depois que o evento é finalizado |

---

## 3. Público

- **Comunidade do campus Belém:** discente, docente e técnico administrativo.
- **Outro campus do IFPA:** discente, docente ou técnico, com campus e vínculo.
- **Público externo:** empreendedor, estudante de escola pública, startup, organização social e comunidade em geral.
- **Coordenação do evento:** quem cria o evento e quem é ligado como organizador.
- **Avaliadores:** contas designadas para dar parecer em trabalhos daquele evento.
- **Visitante:** consulta eventos, baixa anexos e anais e valida certificado, sem conta.

---

## 4. Perfis e designações

O papel da conta e a designação num evento não são a mesma coisa.

### 4.1 Participante

- **Rótulo:** Participante. O papel gravado é `participant`.
- **Entrada:** autocadastro em `/register`. A conta confirma o e-mail antes de usar as telas internas.
- **No menu:** Minha área, Minha apresentação, Minha conta, Certificados. Avaliações só aparece se a conta tiver trabalho designado.
- **Faz:** inscreve-se e cancela a própria inscrição, submete trabalho, envia correção, acompanha os próprios trabalhos e a própria apresentação, responde a pesquisa de satisfação, baixa os próprios certificados, altera nome, e-mail e senha, ativa 2FA e encerra outras sessões.
- **Não faz:** criar evento, abrir a equipe de coordenadores, nem gerir evento em que não foi designado organizador.

O perfil escolhido no cadastro muda os campos:

| Perfil | O que informa |
| --- | --- |
| Discente do campus Belém | Matrícula de 1 a 20 dígitos e curso da lista do campus |
| Docente ou técnico do campus | Detalhe de curso, área ou setor |
| Outro campus do IFPA | Campus, vínculo (discente, docente ou técnico) e curso |
| Empreendedor, startup, organização social, comunidade | Instituição ou organização, quando o perfil exige |
| Estudante de escola pública | Série ou detalhe pedido pelo perfil |

A matrícula não é única. Duas contas podem ter o mesmo número.

### 4.2 Coordenador

- **Rótulo:** Coordenador. O papel gravado é `coordinator`.
- **Entrada:** outro coordenador cria a conta em `/register/coordinator`. A lista dessas contas fica em `/equipe`.
- **No menu:** Painel, Novo evento, Minha conta. Meus certificados só entra no menu se já existir certificado emitido para essa conta. Avaliações só entra se houver designação.
- **Faz:** cria evento e administra os eventos de que é dono. Também administra evento em que foi ligado como organizador.
- **Por evento:** editar, excluir, finalizar, inscritos, novidades, patrocinadores, documentos, atividades, trabalhos, avaliadores, apresentações, presenças, certificados e o PDF de anais ou e-book.
- **Depois de finalizado:** não edita o evento, não mexe em inscritos nem em novidades. A página continua pública. Certificados em lote e anais passam a ser permitidos.

Não existe administrador global. Um coordenador não gere o evento de outro só por ser coordenador.

### 4.3 Organizador do evento

Não é o fluxo normal de cadastro. É uma conta já existente, de participante ou de coordenador, ligada ao evento em `event_organizers`. A partir daí vale `managesEvent`: a mesma gestão do dono naquele evento. Quem não é coordenador continua sem poder criar evento novo nem abrir `/equipe`.

### 4.4 Avaliador

Não há mais cadastro em `/register/reviewer`. Avaliador é quem foi designado num trabalho (`work_reviewers`). A conta pode ser de participante ou de coordenador. O papel antigo `reviewer` ainda abre a área de pareceres, para contas que tenham ficado com ele.

O parecer é uma nota de 0 a 10, uma recomendação (aceitar, aceitar com correções ou reprovar) e comentários, com arquivo quando a recomendação pede. Não é mais uma nota por critério. As tabelas de critério continuam no banco, sem uso nesse envio.

Se o coordenador marca que ele mesmo avalia os trabalhos do evento, o parecer e a decisão daquele trabalho podem ser gravados juntos.

### 4.5 Visitante

Sem sessão. Vê a vitrine, abre o evento, baixa anexos, consulta e baixa anais, valida certificado, cadastra-se e pede recuperação de senha. Rota interna sem sessão vai para `/login`.

### 4.6 E-mail ainda não confirmado

A conta autenticada sem `email_verified_at` não entra no painel, nos trabalhos nem na coordenação. O sistema devolve a pessoa ao aviso de verificação. Saem dessa trava só o aviso, o link de confirmação, o reenvio e o logout.

---

## 5. Permissões

Regras lidas dos middlewares `auth`, `isCoordinator`, `managesEvent` e `isReviewer`, e dos controllers. Não são o resultado de uma nova bateria de testes HTTP.

Legenda: sim = a rota existe para esse estado; não = 403 ou redirect ao login; condicional = depende de designação, confirmação de e-mail ou de já ter certificado.

| Funcionalidade | Visitante | Participante | Coordenador | Quem gere o evento |
| --- | --- | --- | --- | --- |
| Vitrine, página do evento, anexos, anais, validar certificado | sim | sim | sim | sim |
| Cadastro, login, recuperar senha | sim | redireciona se já entrou | redireciona se já entrou | — |
| Painel, minha conta | login | sim, com e-mail confirmado | sim, com e-mail confirmado | sim |
| Meus trabalhos, minha apresentação, inscrição, correção, pesquisa | login | sim | a rota de trabalhos próprios existe; o menu de apresentação é o do participante | — |
| Meus certificados | login | sim | a rota lista os certificados da conta; o menu só mostra se já houver algum | — |
| Avaliações designadas | login | só com designação | só com designação | — |
| Criar evento, novo coordenador, equipe | login | não | sim | não, se a conta não for coordenadora |
| Editar, finalizar, inscritos, trabalhos, pareceres, agenda, presença, certificados, anais | login | não | sim, se for dono ou organizador daquele evento | sim |

Trabalho, arquivo de trabalho e PDF de certificado de outra pessoa respondem 403 para quem não é o autor, o titular ou quem gere o evento.

---

## 6. Organização funcional

```
Público, sem conta
  Vitrine · Página do evento · Anexos · Anais · Validar certificado
  Login · Cadastro · Recuperar senha

Conta com e-mail por confirmar
  Aviso de verificação · Reenviar · Sair

Participante
  Minha área · Meus trabalhos · Minha apresentação
  Certificados · Pesquisa do evento · Minha conta

Coordenação do evento (dono ou organizador)
  Criar/editar · Inscritos · Novidades · Patrocinadores
  Trabalhos · Avaliadores · Apresentações
  Presença e certificados · Anais ou e-book · Finalizar

Parecer
  Avaliações designadas · Formulário do parecer
```

Em todas as telas autenticadas há o menu da conta. A barra de acessibilidade e o VLibras fazem parte do layout comum.

---

## 7. Mapa de navegação

```
/ 
├── /events/{id}
│   ├── /events/{id}/anais
│   ├── /events/{id}/anais/download
│   └── /events/{id}/documentos/{doc}/download
├── /validar-certificado
│   └── /certificado/{codigo}
├── /login · /forgot-password
└── /register

Participante, e-mail confirmado
  /dashboard
  ├── /works/my · /works/{id} · /works/{id}/edit
  ├── /works/my-presentation
  ├── /meus-certificados · /certificates/{id}/download
  ├── /events/{id}/pesquisa
  └── /user/profile

Coordenador
  /dashboard · /events/create
  /register/coordinator · /equipe
  por evento que gerencia:
    ├── /events/edit/{id}
    ├── /events/registered/{id} · /events/{id}/registered/export
    ├── /events/{id}/novidades
    ├── /events/{id}/patrocinadores
    ├── /events/{id}/works
    ├── /events/{id}/apresentacoes
    ├── /events/{id}/certificates
    │   ├── .../issued
    │   ├── .../activities/{id}/presence
    │   └── .../generate/* 
    ├── POST /events/{id}/anais
    └── POST /events/{id}/finalize

Parecer (conta designada)
  /reviews/assigned
  └── /works/{id}/review
```

---

## 8. Telas principais

### Públicas

| Tela | Rota | Função |
| --- | --- | --- |
| Vitrine | `/` | Lista eventos, com carregar mais |
| Evento | `/events/{id}` | Programação, inscrição, anexos, novidades |
| Anais | `/events/{id}/anais` | Página pública do PDF de anais ou e-book |
| Validar certificado | `/validar-certificado` | Consulta pelo código, sem login |
| Resultado | `/certificado/{codigo}` | Certificado válido ou não encontrado |
| Cadastro | `/register` | Cria participante |
| Login | `/login` | Entra na conta |
| Recuperar senha | `/forgot-password` | Pede o link de redefinição |

### Participante

| Tela | Rota | Função |
| --- | --- | --- |
| Minha área | `/dashboard` | Eventos em que participa e atalho para os trabalhos |
| Meus trabalhos | `/works/my` | Submissões e status |
| Trabalho | `/works/{id}` | Autores, parecer devolvido, correção |
| Minha apresentação | `/works/my-presentation` | Data e local dos próprios trabalhos |
| Certificados | `/meus-certificados` | PDFs da conta e link de validação |
| Pesquisa | `/events/{id}/pesquisa` | Satisfação depois do evento |
| Minha conta | `/user/profile` | Nome, e-mail, senha, 2FA, sessões |

### Coordenação

| Tela | Rota | Função |
| --- | --- | --- |
| Painel | `/dashboard` | Eventos que a conta gere |
| Novo evento | `/events/create` | Assistente de criação |
| Editar evento | `/events/edit/{id}` | Dados, prazos, atividades, documentos, equipe |
| Inscritos | `/events/registered/{id}` | Lista, remoção e exportação |
| Novidades | `/events/{id}/novidades` | Comunicados do evento |
| Patrocinadores | `/events/{id}/patrocinadores` | Apoios do evento |
| Trabalhos | `/events/{id}/works` | Submissões, tipos, designação, decisão |
| Apresentações | `/events/{id}/apresentacoes` | Agenda dos trabalhos aceitos |
| Certificados | `/events/{id}/certificates` | Presença, modelo, assinaturas e geração |
| Emitidos | `/events/{id}/certificates/issued` | Auditoria dos PDFs |
| Presença da atividade | `/events/{id}/certificates/activities/{id}/presence` | Lista da atividade |
| Equipe | `/equipe` | Coordenadores criados por essa conta |
| Novo coordenador | `/register/coordinator` | Cria outra conta de coordenador |

### Parecer

| Tela | Rota | Função |
| --- | --- | --- |
| Avaliações | `/reviews/assigned` | Trabalhos designados à conta |
| Parecer | `/works/{id}/review` | Nota, recomendação e arquivo |

---

## 9. Rotas que mudaram de nome ou saíram

| O que a análise de agosto citava | O que existe agora |
| --- | --- |
| `/register/reviewer` | Não existe. A designação é na tela de trabalhos |
| `/events/{id}/anais/coordenacao` | `POST` e `DELETE /events/{id}/anais` |
| `/works/{id}/annals` | Não existe. Anais não são mais por trabalho |
| `/events/{id}/export-csv` | `/events/{id}/registered/export` |
| `/assinaturas` como tela solta de cadastro | Assinaturas entram na configuração de certificados do evento |

Rotas novas em relação àquele mapa: `/equipe`, `/contas/consulta`, `/events/{id}/patrocinadores`, `/events/{id}/pesquisa`, `/email/verification-status`, `/events/{id}/anais/download` e o grupo `/events/{id}/certificates/generate/`.

---

## 10. Funcionalidades

| ID | Funcionalidade | Quem |
| --- | --- | --- |
| F01 | Vitrine com carregar mais | Todos |
| F02 | Página do evento | Todos |
| F03 | Download público de anexos | Todos |
| F04 | Anais ou e-book públicos, quando houver PDF | Todos |
| F05 | Validação de certificado por código | Todos |
| F06 | Cadastro de participante por perfil | Visitante |
| F07 | Confirmação de e-mail | Conta nova |
| F08 | Login, logout, recuperação de senha, 2FA e sessões | Conta |
| F09 | Inscrição e cancelamento da própria inscrição | Participante |
| F10 | Submissão de trabalho e envio de correção | Participante autor |
| F11 | Acompanhamento de status, parecer e apresentação | Participante |
| F12 | Download dos próprios certificados | Titular |
| F13 | Pesquisa de satisfação | Participante do evento |
| F14 | Criar, editar, excluir e finalizar evento | Coordenador dono ou organizador, conforme a ação |
| F15 | Inscritos, exportação e remoção | Quem gere o evento |
| F16 | Novidades, patrocinadores, documentos e atividades | Quem gere o evento |
| F17 | Tipos de trabalho, mínimo e máximo de avaliadores | Quem gere o evento |
| F18 | Designar e remover avaliadores | Quem gere o evento |
| F19 | Parecer com nota de 0 a 10 | Conta designada |
| F20 | Decisão: aceito, correções ou reprovado | Quem gere o evento |
| F21 | Agendar, remarcar e desmarcar apresentação | Quem gere o evento |
| F22 | Presença do evento, da atividade e da apresentação | Quem gere o evento |
| F23 | Gerar certificados por tipo | Quem gere o evento, com evento finalizado |
| F24 | Publicar ou remover o PDF de anais ou e-book | Quem gere o evento, com evento finalizado |
| F25 | Criar outro coordenador | Coordenador |

Criar evento exige papel de coordenador. O restante da gestão do evento exige ser dono ou organizador daquele evento.

---

## 11. Fluxos

### FL01 — Cadastro

1. O visitante abre `/register` e informa nome e e-mail.
2. Escolhe o perfil. Os campos obrigatórios mudam com o perfil (matrícula, curso, campus, instituição).
3. Define a senha e a confirmação.
4. O sistema cria a conta com papel `participant`.
5. Envia o e-mail de confirmação. Sem o clique no link, as telas internas não abrem.

### FL02 — Entrada

1. E-mail e senha em `/login`.
2. Credencial errada permanece no login, sem dizer se o e-mail existe.
3. Credencial certa com e-mail ainda não confirmado vai para o aviso de verificação.
4. E-mail confirmado abre o painel do papel.
5. Sair encerra a sessão.

Há bloqueio por excesso de tentativas do mecanismo de autenticação do Laravel. O número exato e o texto da página de erro não foram revistos nesta revisão.

### FL03 — Criação do evento

O coordenador preenche o assistente: identificação, calendário, imagem, prazos, vagas, e se o evento aceita trabalhos. Se aceita, define o prazo de submissão, os tipos aceitos e o mínimo e o máximo de avaliadores por trabalho. O local do campus Belém é fixo no sistema. Pode ligar outras contas como organizadores do evento.

### FL04 — Vida do evento

Não há coluna de status. A fase sai do calendário, do prazo, das vagas e de `finalized_at`.

```
Publicado
  ├─ prazo ou lotação ──────────► Inscrições encerradas
  └─ início do calendário ──────► Em realização
                                      │
                                      ▼
                               Período encerrado
                                      │
                         coordenador finaliza
                                      ▼
                                 Finalizado
```

Inscrição nova só cabe com prazo vigente, vaga do público daquela pessoa, calendário ainda não iniciado e evento não finalizado. Evento já começado não aceita inscrição, mesmo com prazo aberto.

Finalizado trava edição, inscritos e novidades. A página pública continua. Excluir o evento continua possível para quem o gere.

### FL05 — Inscrição

1. O participante abre o evento e pede inscrição (`POST /events/join/{id}`).
2. O sistema recusa se o motivo for finalizado, calendário encerrado, calendário já iniciado, prazo vencido ou vaga esgotada.
3. Aceita grava o vínculo em `event_user`.
4. "Sair do evento" remove o próprio vínculo (`DELETE /events/leave/{id}`).
5. Quem gere o evento também pode remover um inscrito.

### FL06 — Trabalho

1. Com a janela aberta, o participante envia o arquivo. O status gravado é Submetido.
2. Quem gere o evento designa avaliadores, entre o mínimo e o máximo daquele evento. O status passa a Em avaliação. O primeiro parecer também leva a Em avaliação, se o trabalho ainda estiver só submetido.
3. Cada avaliador envia nota de 0 a 10 e recomendação.
4. A decisão só abre quando todos os designados concluíram e o prazo de submissão do evento encerrou.
5. Aceito grava a versão oficial e o status `final_validated`.
6. Correções devolvem o arquivo ao autor. No reenvio, só quem pediu correção volta a avaliar. A decisão seguinte aceita ou reprova, sem nova rodada de correção.
7. Reprovado encerra o trabalho.
8. Com a versão final definida, a coordenação agenda data, horário e local. O status vai a Agendado. Tirar a agenda devolve a Aprovado.
9. A chamada marca Apresentado ou Ausente.

O model ainda nomeia conflito, retirada, cancelamento e rejeição na triagem. O fluxo de decisão atual não grava essas passagens.

### FL07 — Anais

Depois de finalizar, quem gere o evento envia um PDF de até 40 MB e escolhe anais ou e-book. A página pública passa a oferecer esse arquivo. Remover apaga a publicação. Não há mais URL, DOI nem status de anais por trabalho.

### FL08 — Presença e certificado

1. Quem gere o evento configura organização, instituição, carga horária, modelo e assinaturas.
2. Registra presença geral, presença por atividade e presença da apresentação.
3. Com o evento finalizado, gera os PDFs. Os tipos são participação no evento, participação em atividade e apresentação de trabalho. Avaliador, convidado, organização e coautoria só entram se o evento ligar esses certificados.
4. Cada PDF tem código único e hash. O titular baixa em Meus certificados. Qualquer pessoa confere o código em `/validar-certificado`, sem login. Maiúsculas, minúsculas e espaços não mudam a busca.

### FL09 — Validação do certificado

1. A pessoa informa o código.
2. Código existente abre a página do certificado válido.
3. Código desconhecido informa que não houve correspondência.

---

## 12. Regras de negócio

| ID | Regra |
| --- | --- |
| RN01 | O autocadastro público só cria participante |
| RN02 | Coordenador só é criado por outro coordenador |
| RN03 | Não existe cadastro público nem tela de "novo avaliador" |
| RN04 | E-mail da conta é único |
| RN05 | Matrícula do discente tem de 1 a 20 dígitos e não é única |
| RN06 | Senha segue a regra padrão do Laravel, com confirmação |
| RN07 | Sem e-mail confirmado não há uso das telas internas |
| RN08 | Login inválido não revela se o e-mail tem conta |
| RN09 | Quem já entrou não permanece em login, cadastro ou recuperação de senha |
| RN10 | Gere o evento quem é dono ou quem está em `event_organizers` |
| RN11 | Evento finalizado não se edita e não altera inscritos nem novidades |
| RN12 | Evento finalizado continua público |
| RN13 | Inscrição exige prazo, vaga do público, evento não iniciado e não finalizado |
| RN14 | Submissão depende de o evento aceitar trabalhos e de a janela estar aberta |
| RN15 | Avaliadores por trabalho ficam entre o mínimo e o máximo daquele evento |
| RN16 | Decisão final espera todos os pareceres e o fim do prazo de submissão |
| RN17 | Aceite grava versão final (`final_validated`); correção não se repete na segunda decisão |
| RN18 | Anais são um PDF do evento, anais ou e-book, só após finalizar |
| RN19 | Certificado em lote só sai com o evento finalizado |
| RN20 | Cada certificado tem código único de validação pública |
| RN21 | A validação do certificado não exige login |
| RN22 | Trabalho e certificado de terceiro respondem 403 |
| RN23 | Anexo do evento é público; arquivo de trabalho e PDF de certificado não são |
| RN24 | Formulários de escrita exigem sessão e token CSRF |
| RN25 | Falha no envio de e-mail não desfaz a gravação que já ocorreu |
| RN26 | A chave que ignora prazos e vagas só funciona com a aplicação em ambiente local |

---

## 13. Validações principais

Não é a lista de mensagens vista numa sessão de navegação. É o que os validadores do código exigem hoje.

| Ação | Regra |
| --- | --- |
| Cadastro | Nome obrigatório, só letras e espaços. E-mail obrigatório, único. Papel `participant` no autocadastro. Perfil obrigatório para participante |
| Discente do campus Belém | Matrícula obrigatória, 1 a 20 dígitos. Curso obrigatório, dentro da lista do campus |
| Outro campus | Campus, vínculo e curso obrigatórios. Matrícula opcional, no mesmo intervalo |
| Parecer | Recomendação obrigatória. Nota numérica de 0 a 10. Arquivo obrigatório quando a etapa pede correção ou reavaliação |
| Decisão | Só depois do prazo de submissão e com todos os pareceres concluídos. Correção pede prazo futuro e arquivo para o autor. Aceite pede a versão oficial |
| Anais | Evento finalizado. Tipo anais ou e-book. PDF de no máximo 40 MB |
| Certificado em lote | Evento finalizado, salvo o modo manual de ensaio, que só existe fora de produção |

---

## 14. Conclusão

O ConectaIFPA cobre o ciclo do evento acadêmico numa aplicação só: divulgação, inscrição, trabalho científico, presença e certificado verificável. O desenho atual separa papel de conta e designação no evento. Participante se cadastra sozinho. Coordenador cria coordenador. Organizador e avaliador entram por ligação ao evento ou ao trabalho, não por um terceiro formulário de cadastro.

As regras que mais mudaram desde agosto estão concentradas em quatro pontos. O cadastro deixou de ser só aluno interno ou externo. O parecer deixou de ser por critério. Os anais deixaram de ser uma ficha por trabalho e passaram a ser um PDF do evento. O certificado passou a ter geração explícita, vários tipos e a depender da finalização.

Esta análise descreve essas regras a partir do código de 15 de dezembro de 2026. Ela não repete a sessão de telas de agosto e não reclassifica os defeitos encontrados naquela data.

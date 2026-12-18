# Resumo técnico do ConectaIFPA

**Situação:** código do repositório em 15 de dezembro de 2026  
**Produto:** plataforma web de eventos acadêmicos do IFPA — Campus Belém  
**Endereço de produção citado no projeto:** https://conectaifpa.laravel.cloud/

Este texto descreve o sistema como ele está implementado. A análise funcional no mesmo conjunto de documentos foi reescrita na mesma data e descreve o mesmo comportamento.

---

## 1. O que o sistema faz

O ConectaIFPA concentra, numa aplicação só, o que no campus estava espalhado entre cartaz, planilha, e-mail e certificado feito à mão:

- vitrine pública do evento, com página, anexos, atividades, novidades e patrocinadores;
- inscrição do participante, com vaga por público e prazo;
- submissão de trabalho, parecer, decisão da coordenação, correção e apresentação;
- presença no evento, na atividade e na apresentação;
- certificado em PDF, com código que qualquer pessoa confere sem login;
- anais ou e-book do evento, em PDF, publicados depois que o evento é finalizado.

A pergunta que o trabalho responde é como uma aplicação web centraliza e organiza esse ciclo no Campus Belém.

---

## 2. Stack e onde cada parte roda

| Parte | Tecnologia |
| --- | --- |
| Aplicação | PHP, Laravel 12, páginas Blade, Vite |
| Interface | Tailwind, com trechos de Bootstrap, DataTables e SweetAlert |
| Banco | PostgreSQL no Supabase |
| Arquivos | Supabase Storage, separado por uso |
| Hospedagem | Laravel Cloud |
| E-mail | Resend, com fila e limite de ritmo |
| PDF do modelo de certificado | Ghostscript e Poppler no mesmo servidor da aplicação |
| Acesso | Laravel Fortify e Jetstream (conta, senha, 2FA, sessões) |

O navegador só fala com a aplicação, por HTTPS. A aplicação fala com o Postgres, com a API de arquivos do Supabase e com a API do Resend. O remetente padrão é `nao-responda@conectaifpa.com.br`. Se o e-mail falha, a inscrição, o parecer, a decisão ou o certificado já gravados permanecem.

O desenho interno é MVC. A regra de negócio que não cabe num controller foi indo para serviços (`CertificateIssuer`, `EventMailer`, `WorkScoreService`) e para os próprios models, sobretudo `Event` e `Work`.

---

## 3. Quem entra e o que pode fazer

A conta tem um papel. Os papéis que a interface nomeia são Participante, Coordenador, Avaliador, Convidado e Organizador. Na operação corrente, avaliador e organizador são sobretudo **designações num evento ou num trabalho**, não um cadastro obrigatório à parte.

| Quem | Como entra | O que faz |
| --- | --- | --- |
| Visitante | Sem conta | Vê a vitrine, abre o evento, baixa anexos e anais, valida certificado, cadastra-se e recupera a senha |
| Participante | `/register` | Inscreve-se, submete trabalho, envia correção, acompanha apresentação e baixa os próprios certificados |
| Coordenador | Conta criada por outro coordenador, em `/register/coordinator` | Cria evento e, sendo o dono, administra o ciclo inteiro |
| Organizador do evento | Conta já existente, ligada em `event_organizers` | Gere aquele evento junto com o dono (`managesEvent`) |
| Avaliador do trabalho | Conta de participante ou de coordenador designada em `work_reviewers` | Envia o parecer dos trabalhos que recebeu |

Não há um administrador global. Cada coordenador vê e manda nos eventos de que é dono ou organizador.

A área de pareceres abre para quem tem o papel Avaliador **ou** para quem já tem ao menos uma designação. O coordenador do evento pode marcar que ele mesmo avalia os trabalhos daquele evento. Nesse caso, o parecer e a decisão podem ser gravados no mesmo ato.

A rota `/register/reviewer` não existe mais. Equipe de coordenação fica em `/equipe`.

Antes de usar as telas internas, a conta precisa confirmar o e-mail. Sem a confirmação, o sistema devolve a pessoa para o aviso de verificação.

### Perfis de participante

O autocadastro não é só “aluno do IFPA” ou “aluno externo”. O participante escolhe um perfil:

- do campus Belém: discente, docente ou técnico administrativo;
- de outro campus do IFPA, com vínculo e campus;
- de fora: empreendedor, estudante de escola pública, startup, organização social ou comunidade em geral.

Discente do campus Belém informa matrícula de 1 a 20 dígitos e um curso da lista do campus. A matrícula **não é única** no banco: a restrição de unicidade foi removida. Docente e técnico informam um detalhe de curso, área ou setor. Perfis externos informam a instituição ou a organização quando o perfil exige.

---

## 4. Autorização

Três middlewares separam o acesso:

- `auth` — exige sessão;
- `isCoordinator` — criar evento, criar outro coordenador, ver a equipe;
- `managesEvent` — editar, finalizar, inscritos, trabalhos, pareceres, apresentações, presença, certificados e anais **daquele** evento;
- `isReviewer` — na prática, `canAccessReviewerArea()`: papel de avaliador ou designação existente.

Recurso de outra pessoa (trabalho, arquivo, certificado) continua negado com 403 para quem não é autor, titular ou quem gere o evento. Visitante em rota interna é enviado ao login.

`/meus-certificados` lista os certificados da conta autenticada, qualquer que seja o papel, desde que o `user_id` seja o dela. Coordenador e avaliador não ficam mais barrados nessa tela só pelo papel. Se não houver certificado emitido para a conta, a lista vem vazia.

---

## 5. Ciclo do evento

O evento não tem uma coluna `status`. A fase sai das datas, das vagas e de `finalized_at`.

1. **Publicado.** Aceita inscrição enquanto o prazo não venceu, há vaga do público daquela pessoa, o calendário ainda não começou e o evento não foi finalizado.
2. **Inscrições encerradas.** Prazo vencido ou lotação. Há vaga geral e também vaga por público.
3. **Em realização.** O calendário começou. A inscrição fecha mesmo que o prazo ainda não tenha vencido.
4. **Período encerrado.** O calendário acabou.
5. **Finalizado.** O coordenador confirma. Não há desfazer. Edição, inscritos e novidades param. A página continua pública. A emissão em lote de certificados e a publicação dos anais passam a ser permitidas.

Submissão de trabalho é outra janela. O evento pode não aceitar trabalhos. Se aceita, há prazo próprio, tipos aceitos e um mínimo e um máximo de avaliadores por trabalho. Esses limites são do evento, não um 1 e 2 fixos.

Há uma chave que solta prazos e vagas, mas ela só vale com `APP_ENV=local`. Em produção é ignorada.

---

## 6. Ciclo do trabalho

O trabalho entra como **Submetido**. Passa a **Em avaliação** quando recebe avaliadores ou quando chega o primeiro parecer.

O parecer atual é uma nota de 0 a 10, uma recomendação (aceitar, aceitar com correções ou reprovar) e comentários. Pode ir acompanhado de arquivo. As tabelas de critério por evento ainda existem, de uma etapa anterior. O envio do parecer não grava mais uma nota por critério. Enquanto a nota final não é lançada à mão pela coordenação, o sistema sugere a média simples dos pareceres enviados.

A decisão da coordenação só abre quando todos os avaliadores designados concluíram e o prazo de submissão do evento encerrou. As saídas são:

- **Aceito.** O arquivo oficial vira a versão final. O status gravado é `final_validated` (Aprovado, versão final definida).
- **Correções.** O autor reenvia o arquivo. O trabalho volta a Em avaliação, e só reavalia quem tinha pedido correção. Na decisão seguinte só cabe aceitar ou reprovar.
- **Reprovado.** O fluxo daquele trabalho encerra.

Com a versão final definida, a coordenação agenda data, horário e local. O status vai a **Agendado**. Remover a agenda devolve a Aprovado. A chamada marca **Apresentado** ou **Ausente**.

O model ainda nomeia conflito, retirada, cancelamento e rejeição na triagem. O fluxo de decisão atual não grava essas passagens. O antigo status “publicado nos anais” foi convertido em Apresentado.

Cada envio relevante do arquivo gera uma linha em `work_versions`.

---

## 7. Anais

Os anais deixaram de ser um registro por trabalho, com URL e observação. São **um PDF do evento**, classificado como anais ou e-book, de até 40 MB. A publicação só é aceita depois da finalização. A página pública é `/events/{id}/anais` e o download é `/events/{id}/anais/download`. Sem arquivo publicado, o download responde 404.

---

## 8. Certificados

A emissão em lote exige evento finalizado. Há botões de geração, não só um efeito colateral da presença. Os tipos são:

| Tipo | Quando entra |
| --- | --- |
| Participação no evento | Presença geral |
| Participação em atividade | Presença na atividade |
| Apresentação de trabalho | Trabalho marcado como apresentado |
| Avaliador, convidado, organização e coautoria | Opcionais, ligados por evento |

O PDF guarda código único e hash do conteúdo. A consulta pública é `/validar-certificado` e `/certificado/{codigo}`, sem login. O código é comparado sem espaços e sem diferença de maiúsculas.

Assinaturas ficam no cadastro do evento e entram no PDF. O modelo visual do certificado pode ser ajustado na própria tela, com apoio de Ghostscript e Poppler para rasterizar o PDF de fundo.

---

## 9. Dados que importam

O núcleo relacional:

- `users` — conta, papel, perfil de participante, matrícula, vínculo;
- `events` — dono, calendário, prazos, vagas, submissões, `finalized_at`, arquivo de anais;
- `event_user` — inscrição;
- `event_organizers` — quem gere o evento além do dono;
- `works`, `work_authors`, `work_reviewers`, `reviews`, `work_versions`, `work_presentations`;
- `activities`, `event_guests` e o vínculo entre os dois;
- `presenca_evento` e `presenca_atividade`, um registro por par;
- `certificados`, `assinaturas` e `assinatura_event`;
- documentos, novidades, patrocinadores, sessões e respostas da pesquisa de satisfação.

Arquivos não ficam no disco da aplicação. Vão a buckets do Supabase: evento, trabalho, correção, versão oficial, retorno entre avaliador e coordenação, anais, assinatura, certificado e modelo.

---

## 10. Correspondência e pesquisa

Os avisos saem pela fila: inscrição confirmada, trabalho submetido, avaliador designado, decisão registrada, apresentação agendada, certificado disponível, novidade publicada e pesquisa de satisfação. O ritmo fica abaixo do limite da API do Resend. Uma falha de entrega não desfaz a gravação.

Depois do evento, o participante autenticado pode responder a pesquisa de satisfação daquele evento. A coordenação vê o resultado e pode reenviar o convite.

---

## 11. O que a análise de agosto não descreve mais

| Em 12 de agosto de 2026 | Agora |
| --- | --- |
| Rótulo de perfil “Aluno” | “Participante” |
| Cadastro só de aluno interno ou externo | Nove perfis, inclusive docente, técnico e comunidade |
| Matrícula com exatamente 12 dígitos e única | 1 a 20 dígitos, sem unicidade |
| Conta de avaliador em `/register/reviewer` | Designação no trabalho; a rota de cadastro de avaliador saiu |
| Parecer por critério | Nota única de 0 a 10 e recomendação |
| Anais por trabalho, com URL | Um PDF de anais ou e-book por evento, após finalizar |
| Status “Publicado nos anais” | Convertido para Apresentado |
| Emissão de certificado sem botão claro | Geração explícita, em lote, com o evento finalizado |
| Tipos vistos: atividade e apresentação | Também participação, avaliador, convidado, organização e coautoria |
| Escopo do coordenador só inferido | Dono ou organizador ligado ao evento |
| Primeiro acesso caía no painel | A conta precisa confirmar o e-mail antes das telas internas |

Os achados daquele teste (problemas P-01 a P-15, capturas e códigos HTTP) não foram reexecutados nesta revisão. Eles documentam o ambiente daquela data.

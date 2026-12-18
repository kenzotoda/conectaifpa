# Diagramas do ConectaIFPA

Textos para o capítulo de projeto do TCC. As figuras foram desenhadas a partir do código em dezembro de 2026: modelos, rotas e controladores. Onde a tela resume e o banco detalha, o texto segue o que o sistema grava.

Para inserir no trabalho, use página paisagem e o arquivo SVG de cada figura. No Word, Inserir → Imagens → Este dispositivo. Ajuste a numeração (Figura 1, Figura 2…) à do capítulo.

---

## 1. Casos de uso

![Casos de uso do ConectaIFPA](01-casos-de-uso.svg)

**Figura 1 — Casos de uso do ConectaIFPA, agrupados por divulgação, gestão científica e certificação.**

O desenho responde quem usa o sistema e para quê. Há quatro atores. O visitante não tem conta: consulta a vitrine, abre o evento, lê os anais, cria cadastro, recupera a senha e valida um certificado. O participante é um visitante autenticado, por isso a seta de generalização aponta para o visitante. Com a conta, ele se inscreve, cancela a própria inscrição, submete trabalho, envia correção, acompanha o andamento e baixa o certificado.

O coordenador é quem cria o evento e responde por ele. Publica, gere a lista de inscritos, designa avaliadores, registra a decisão, agenda a apresentação, publica os anais, marca presença, finaliza o evento e emite os certificados. O avaliador não é um quinto tipo obrigatório de cadastro. É a pessoa designada naquele trabalho. A conta designada pode ser de participante ou de coordenador. O papel antigo de avaliador ainda abre a área de pareceres, mas a operação corrente é a designação.

Três grupos bastam para a banca enxergar o produto. Divulgação e inscrição cobrem a vitrine e a vaga. Gestão científica cobre do arquivo submetido aos anais. Certificação e encerramento cobrem presença, fechamento do evento e o PDF com código público.

Ficou de fora do desenho, de propósito, o que repetiria esses casos. Quem está ligado ao evento como organizador executa a gestão daquele evento junto com o dono, sem virar outro ator. Novidade, patrocinador, documento e pesquisa de satisfação são manutenção do evento já publicado. A cor da linha indica só o ator principal de cada caso.

---

## 2. Modelo conceitual

![Modelo conceitual do ConectaIFPA](02-modelo-conceitual.svg)

**Figura 2 — Modelo conceitual do núcleo persistido. A linha tracejada liga o trabalho à apresentação sem atravessar o parecer.**

O ConectaIFPA guarda três núcleos no mesmo banco. O primeiro é a pessoa e o evento. Um usuário cria vários eventos. O mesmo usuário se inscreve em vários eventos, e um evento tem vários inscritos. Também pode organizar eventos de que não é o dono. O evento tem calendário, prazos, vagas por público, a escolha de aceitar ou não trabalhos e a data em que foi finalizado.

O segundo núcleo é o trabalho. Ele pertence a um evento e a quem o submeteu. Tem autores, designações de avaliador, pareceres e, no máximo, uma apresentação. O parecer vigente é uma nota de 0 a 10, uma recomendação (aceitar, aceitar com correções ou reprovar) e o comentário ao autor. As tabelas de critério por evento continuam no banco, de uma etapa anterior. O envio do parecer atual não grava nota por critério.

O terceiro núcleo é a certificação. Presença no evento é um registro por pessoa. Presença na atividade é outro, também um por pessoa. O certificado nasce do evento, leva tipo, código único, hash do conteúdo e o PDF. Pode apontar para a pessoa, o trabalho, a atividade, o convidado ou o autor, conforme o tipo.

O quadro abaixo completa as ligações que uma linha cruzando o desenho esconderia. A leitura é sempre “o lado esquerdo para o lado direito”.

| Ligação | Cardinalidade | Onde o sistema guarda |
| --- | --- | --- |
| Usuário cria Evento | 1 : N | `events.user_id` |
| Usuário inscreve-se em Evento | N : N | `event_user` |
| Usuário organiza Evento | N : N | `event_organizers` |
| Evento possui Trabalho | 1 : N | `works.event_id` |
| Usuário submete Trabalho | 1 : N | `works.submitter_user_id` |
| Trabalho possui Autor | 1 : N | `work_authors` |
| Autor vincula Usuário | N : 0..1 | conta opcional do autor |
| Trabalho possui Designação | 1 : N | `work_reviewers` |
| Designação aponta o avaliador | N : 1 | `reviewer_user_id` |
| Trabalho possui Parecer | 1 : N | `reviews` |
| Parecer aponta o avaliador | N : 1 | `reviews.reviewer_user_id` |
| Trabalho possui Versão do arquivo | 1 : N | `work_versions` |
| Trabalho possui Apresentação | 1 : 0..1 | `work_presentations` |
| Apresentação aponta Sessão | N : 0..1 | sessão opcional |
| Evento possui Sessão | 1 : N | `event_sessions` |
| Evento possui Atividade | 1 : N | `activities` |
| Atividade possui subatividade | 1 : N | `parent_activity_id` |
| Evento possui Convidado | 1 : N | `event_guests` |
| Convidado vincula Usuário | N : 0..1 | conta opcional |
| Atividade relaciona Convidado | N : N | `activity_event_guest` |
| Presença no evento | um par usuário–evento | `presenca_evento` |
| Presença na atividade | um par usuário–atividade | `presenca_atividade` |
| Evento possui Certificado | 1 : N | `certificados` |
| Certificado aponta Usuário, Trabalho, Atividade, Convidado ou Autor | N : 0..1 em cada uma | conforme o tipo |
| Assinatura usada no Evento | N : N | `assinatura_event` |
| Documento, novidade, patrocinador e pesquisa | 1 : N a partir do evento | tabelas próprias |

Os tipos de certificado emitidos são participação, atividade, apresentação, avaliador, convidado, organização e coautor. Os quatro últimos dependem de o evento ligá-los. O tipo publicação foi retirado: os anais são um arquivo do evento, não um certificado por trabalho.

---

## 3. Atividades do ciclo do evento

![Atividades do ciclo do evento](03-atividades.svg)

**Figura 3 — Atividades do ciclo do evento. A coluna da direita continua a numeração da esquerda.**

A figura acompanha um evento do anúncio ao certificado. O coordenador publica. O sistema mostra na vitrine. O participante pede inscrição e o sistema confere, nesta ordem, se o evento já foi finalizado, se o calendário já acabou, se já começou, se o prazo de inscrição venceu e se a vaga daquele público acabou. Qualquer um desses motivos recusa a inscrição. Evento já iniciado não aceita inscrição nova, mesmo com prazo aberto.

Se o evento não recebe trabalhos, o caminho segue para a presença e o encerramento, no passo 16. Se recebe, o participante envia o arquivo enquanto a janela de submissão está aberta. O status inicial gravado é Submetido. O coordenador designa avaliadores dentro do mínimo e do máximo definidos no evento, e o trabalho passa a Em avaliação. Cada avaliador devolve uma nota de 0 a 10 e uma recomendação.

A decisão da coordenação só se abre quando dois fatos se encontram: todo avaliador designado enviou o parecer e o prazo de submissão do evento encerrou. A decisão tem três saídas. Aceito grava a versão oficial do arquivo e o status Aprovado, que no banco se chama versão final definida. Reprovado encerra o trabalho. Correções devolvem o arquivo ao participante. Quando ele reenvia, o trabalho volta a Em avaliação, e só reavalia quem tinha pedido correção. Nessa segunda decisão a coordenação aceita ou reprova. Não pede outra rodada de correção.

Depois do aceite, o coordenador agenda data, horário e local. O status vai a Agendado. Mais tarde marca a apresentação como apresentada ou ausente. Em paralelo ao fim do evento, registra a presença geral e a presença nas atividades e finaliza. A emissão em lote do PDF exige o evento finalizado. Cada certificado sai com um código. Qualquer pessoa confere esse código na página pública, sem login.

Há um atalho que o desenho não transforma em segundo fluxo, para não duplicar a figura. Se o coordenador marcou que ele mesmo avalia os trabalhos daquele evento, o parecer e a decisão podem ser gravados no mesmo ato. O resultado no trabalho é o mesmo: aceito, correção ou reprovado.

---

## 4. Estados do trabalho e do evento

![Estados do trabalho e do evento](04-estados.svg)

**Figura 4 — Estados do trabalho, à esquerda, e fases do evento, à direita. Contorno duplo encerra o fluxo.**

O trabalho tem uma coluna de status. O evento não tem. Por isso a figura junta dois desenhos diferentes.

No trabalho, o arquivo entra como Submetido. Passa a Em avaliação quando o coordenador designa avaliadores ou quando chega o primeiro parecer. Dali saem três decisões. Correção necessária espera o autor. O reenvio traz o trabalho de volta a Em avaliação. Aprovado significa que a coordenação validou a versão final. Reprovado para. De Aprovado, a agenda definida leva a Agendado. Tirar a agenda devolve a Aprovado. Da agenda, a chamada marca Apresentado ou Ausente. Esses dois, junto com Reprovado, fecham o percurso desenhado.

O modelo ainda nomeia outros status: conflito entre pareceres, retirada solicitada, retirado, cancelado e rejeitado na triagem. Eles existem nas constantes do trabalho e a tela sabe exibir conflito, se aparecer. O fluxo atual de decisão não grava essas passagens. Também existiu o status “publicado nos anais”. Uma migração já o converteu em Apresentado. Anais, hoje, são o arquivo publicado no evento.

No evento, a fase é calculada. Publicado é o evento que já existe e ainda pode receber inscrição. A inscrição encerra por prazo ou por lotação. O início do calendário também encerra a inscrição e leva o evento a Em realização, tenha ou não passado antes pelo estado de inscrições encerradas. O fim do calendário abre o período encerrado. Finalizado só acontece quando o coordenador confirma. Não há volta. É essa confirmação que libera a emissão em lote dos certificados.

A janela de submissão de trabalhos não é uma dessas fases. É outra regra, com prazo próprio, e o evento pode simplesmente não aceitar trabalhos.

---

## 5. Implantação

![Implantação do ConectaIFPA](05-implantacao.svg)

**Figura 5 — Implantação. O navegador fala só com a aplicação. Banco, arquivos e e-mail ficam em serviços separados.**

O usuário, com ou sem conta, chega por HTTPS à aplicação publicada no Laravel Cloud. É uma aplicação Laravel 12 no desenho MVC: rotas, controllers, models e páginas Blade. As regras de inscrição, trabalho, parecer, presença e certificado rodam nesse nó. Ghostscript e Poppler rodam no mesmo servidor, só para montar a imagem do modelo de certificado.

Os dados relacionais ficam no PostgreSQL do Supabase. Os arquivos não ficam no disco da aplicação. Vão ao Storage do Supabase, em áreas separadas: imagem e anexo do evento, trabalho original, correção, versão oficial, retorno do avaliador, anais, assinatura, certificado e modelo visual. A aplicação acessa esse armazenamento pela API do Supabase.

O e-mail sai pela API do Resend, a partir de uma fila, com ritmo limitado para não estourar o limite do serviço. O remetente padrão é nao-responda@conectaifpa.com.br. Se o envio falha, a ação que já foi gravada — inscrição, parecer, decisão, certificado — permanece. O e-mail é aviso, não é a transação.

A validação do certificado não cria outro sistema. É a mesma aplicação, numa rota pública. O visitante informa o código e a aplicação confere o registro no banco.

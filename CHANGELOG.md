# Changelog - mod_satisfactionsurvey

Todas as alterações notáveis deste plugin são documentadas neste ficheiro.
O formato segue as convenções de [Keep a Changelog](https://keepachangelog.com/)
adaptadas ao versionamento de plugins Moodle (`YYYYMMDDXX`).

## [1.0.9] - 2026-12-03 (build 2026120301)

- A página «Situação do estudante» lista os inquéritos que não estão
  pendentes para a conta e o motivo de cada um: não obrigatório, disponibilidade
  desligada, fora do prazo, actividade oculta, inscrição expirada, suspensa ou
  ainda não iniciada, método de inscrição desactivado, falta de capacidade,
  grupo, isenção ou papel de docente/gestor nos inquéritos gerais.
- Confirmação antes de «Tornar opcional» em massa.
- Novo indicador «Estudantes únicos» no painel: número de estudantes que
  responderam a pelo menos um inquérito, contados uma só vez. O indicador
  «Respondidos» continua a contar uma resposta por estudante e por inquérito
  (ambos têm explicação ao passar o rato). Os 8 indicadores ficam em duas
  linhas de quatro.
- O nome da actividade passa a «SIGAQ Survey» / «Inquérito SIGAQ», para não se
  confundir com a actividade «Inquérito» do núcleo do Moodle.
- Removido o botão de reinício da OPcache do PHP na página de diagnóstico; o
  estado da OPcache continua visível apenas como informação.
- Código PHP conforme o Moodle Coding Style (moodle-cs, 0 erros e 0 avisos).
- JavaScript AMD reconstruído com o grunt do Moodle (eslint sem erros e com
  source maps).
- Workflow de integração contínua (moodle-plugin-ci) em `.github/workflows`.
- Correcções:
  - Exportação de privacidade (RGPD) encontra agora os rascunhos em que o
    utilizador aparece como docente avaliado.
  - A ligação da notificação push na app Moodle deixa de ser codificada duas
    vezes.
  - A cópia de segurança converte correctamente as ligações para o inquérito.
  - Os ficheiros da introdução são servidos com o contexto correcto na app.
  - O perfil «Qualidade» (papel de sistema) consegue pré-visualizar as
    perguntas de inquéritos de disciplinas onde não está inscrito.
  - O bloqueio em páginas sem login de disciplina usa agora o hook
    `before_http_headers` do Moodle em vez da função antiga em lib.php, que
    gerava avisos de programador.
  - O aviso automático de inquéritos pendentes volta a reaparecer depois de
    «Responder mais tarde»: um erro de JavaScript (`finally` numa promessa
    jQuery) parava a verificação periódica após a primeira vez.
  - A página volta a recarregar quando o inquérito fecha durante a contagem
    decrescente (mesmo erro de `finally`).
  - As páginas de bloqueio e de relatórios definem o contexto da página antes
    de formatar textos (avisos de programador e filtros no contexto errado).
  - Os dados dos gráficos do painel e os mapas da criação em massa passam a
    ser enviados num elemento JSON da página em vez de argumentos de
    JavaScript, evitando avisos de programador em sites grandes.
- Testes PHPUnit actualizados: 201 testes passam em PostgreSQL.

## [1.0.8] - 2026-12-01 (build 2026120100)

- Acções em massa «Tornar obrigatório» / «Tornar opcional» no separador
  Inquéritos do painel, com notificação automática de novo inquérito.
- Etiqueta «Não obrigatório» na lista de inquéritos.

## [1.0.7] - 2026-11-09 (build 2026110900)

- A pergunta de docente passa a listar os docentes elegíveis sem grupo da
  própria disciplina para estudantes também sem grupo. Quando existem grupos
  no perfil do estudante, continua a exigir pelo menos um grupo partilhado.
- Mantém a selecção automática de um único docente na Web e na app Moodle.
  Exclui contas suspensas, além de exigir inscrição activa e a capacidade de
  ser avaliado. As respostas já submetidas mantêm os respectivos docentes.

## [1.0.6] - 2026-10-27 (build 2026102700)

- Inclui escolhas únicas e listas pontuáveis na média, no desvio padrão, no
  ranking e nos gráficos; reconhece escalas textuais completas de cinco níveis.
- Calcula os valores de respostas históricas em memória, preservando conteúdo,
  anonimato e opções originais, sem exigir novas submissões.
- Exclui texto livre, categorias sem escala e «Não se aplica» dos cálculos.
- A média global pondera o número de respostas e o desvio padrão amostral
  inclui variação dentro e entre perguntas, em vez de uma média de desvios.
- Renova o cache após submissão Web/App e alterações de perguntas; rejeita
  estatísticas guardadas no formato de cálculo anterior.
- Reutiliza a pontuação no índice do painel, nas análises por docente e nos
  indicadores de exportação, mantendo os gráficos de distribuição das escolhas.

## [1.0.5] - 2026-10-22 (build 2026102210)

- Substitui «Definir abertura» por «Definir datas», com abertura, bloqueio e fecho
  na mesma operação em massa, usando data/hora e fuso horário nativos do Moodle.
- Cada data pode ser mantida, definida ou removida explicitamente; por omissão
  nenhuma data é alterada. A selecção pode combinar as três operações.
- Valida a ordem final das datas e as permissões em toda a selecção antes de
  guardar. Um conflito impede alterações parciais.
- Sincroniza estado, calendário, cache e auditoria; mantém o ajuste por dias,
  as restantes configurações e as respostas existentes.

## [1.0.4] - 2026-10-22 (build 2026102209)

- Actualiza a versão pública para 1.0.4 e o build interno para 2026102209,
  permitindo a actualização das revisões anteriores pelo Moodle.
- Inclui a definição de data e hora de abertura em massa e todas as
  funcionalidades e correcções da última revisão 1.0.3.
- Cada nova entrega passa a incrementar a versão pública e o build interno.
- Sem alterações ao esquema, aos dados, às configurações ou às permissões.

## [1.0.3] - 2026-10-22 (revisão 2026102208)

- Adiciona «Definir abertura» à selecção em massa, com selector de data e hora
  nativo do Moodle e o mesmo fuso horário dos restantes formulários.
- Valida datas e permissões de toda a selecção antes de guardar; conflitos
  são apresentados no formulário sem alterações parciais.
- Preserva bloqueio, encerramento e conteúdo; sincroniza calendário, estado,
  cache de disciplinas e auditoria. Repetir a mesma data não duplica alterações.
- Mantém os botões de aumentar/diminuir dias.

### Revisão do diagnóstico (2026102207)

- Uniformiza botões e espaçamento nas configurações de comunicação.
- Reorganiza o diagnóstico em cartões de estado, filtros, tabela de regras,
  situação individual e detalhes técnicos expansíveis, sem título duplicado.
- Mostra nomes de disciplinas, datas agrupadas, visibilidade e razões de bloqueio.
- Distingue configuração local de confirmação da entrega de push.
- Testes e reposição de OPcache exigem POST e sesskey; redireccionamento
  evita repetir acções ao actualizar a página. A consulta não envia mensagens.

### Revisão do nome da área (2026102206)

- Renomeia «Simular estudante» para «Situação do estudante» nos botões,
  título, navegação e documentação, para descrever a consulta disponível.
- Mantém a versão pública 1.0.3 e actualiza o build para renovar os textos.

### Revisão da pesquisa (2026102205)

- Corrige a pesquisa e a selecção de contas no Moodle 4.5 usando core_user\fields.
- Pesquisa automática na simulação e nas permissões individuais: aguarda uma
  pausa breve na escrita, cancela pesquisas anteriores e preserva resultados actuais.
- Estado de pesquisa acessível e renderização segura de nomes e números.
- Ligação explícita «Voltar ao painel» na simulação.
- Pesquisa manual continua disponível quando o JavaScript está desactivado.

### Publicação 1.0.3 (2026102204)

- Actualiza a identificação pública do pacote para 1.0.3.
- Build interno superior ao da 1.0.2 para permitir a actualização pelo Moodle.
- Mantém o botão global de activação/desactivação na navbar e todas as
  funcionalidades e correcções da revisão anterior.
- Sem alterações ao esquema, aos dados, às configurações ou às permissões.

## [1.0.2] - 2026-10-22 (revisão 2026102203)

- Botão para activar/desactivar globalmente o atalho SIGAQ Dashboard na navbar,
  com a mesma opção nas definições do plugin.
- Acesso protegido por configure, POST e sesskey; guarda o estado explícito
  e regista a alteração pelo botão na auditoria.
- Ocultar o atalho preserva permissões, acesso directo e inquéritos dos estudantes.
- A opção fica activa por omissão, mantendo o comportamento das instalações existentes.

### Revisão de permissões de gestores (2026102202)

- Gestores do sistema recebem auditoria, gestão de permissões, definições
  e diagnóstico por capacidades nativas, em vez de verificações exclusivas de administrador.
- Permissões individuais: retirar funções de uma conta através de um papel
  dedicado com proibições nativas, sem modificar os restantes gestores.
- Desmarcar restrições repõe as permissões dos papéis existentes. Alterações
  são auditadas; administradores gerais preservam o acesso de recuperação.
- A actualização concede auditoria aos papéis Gestor sem definição anterior,
  preservando permissões explicitamente personalizadas.
- Mantém a identificação pública 1.0.2 e o esquema das tabelas do plugin.

### Revisão de pré-visualização e simulação (2026102201)

- Pré-visualização ao editar mensagens nas configurações: Web, App e resumo
  push ilustrativo, com substituição de variáveis por dados de exemplo.
- Simulação de estudante acessível pelo Dashboard e pelas configurações de
  comunicação: pesquisa de conta, pendências, aviso previsto e bloqueios.
- Usa as regras actuais e estado calculado sem reutilizar ou alterar o cache
  de pendência do estudante; não envia avisos nem consulta conteúdo de respostas.
- Acesso à simulação protegido pela permissão global de ver o Dashboard.
- Mantém a versão pública 1.0.2 e o esquema da base de dados.

### Revisão de mensagens partilhadas (2026102200)

- Web e App obtêm os textos de pendência e bloqueio da mesma configuração,
  incluindo variáveis de disciplina, site e número de inquéritos.
- O aviso inicial na App usa o título e corpo de pendência; ao impedir a
  abertura de uma disciplina, usa os textos de bloqueio correspondentes.
- A área de inquéritos da App mostra o aviso configurado e consulta os textos
  actuais ao abrir/reabrir, mesmo quando a estrutura da página está em cache.
- As notificações enviadas continuam a usar a mensagem comum do Moodle;
  alterações de texto aplicam-se aos próximos envios, sem reescrever o histórico.
- Mantém a identificação pública 1.0.2 e todas as correcções anteriores.

### Revisão de alinhamento (2026102107, 2026-10-21)

- Descrição renderizada na mesma área do aviso de anonimato, partilhando
  os limites esquerdo e direito independentemente da coluna usada pelo tema.
- Preserva a formatação do editor e o processamento nativo de filtros,
  imagens e ligações; conteúdos largos ficam contidos na descrição.
- Novo build interno para aplicar esta correcção a instalações da 1.0.2
  anterior (2026102106), sem alterar o esquema da base de dados.

### Distribuição inicial (2026102106)

- Edição de distribuição baseada na 2.24.79, mantendo todas as correcções,
  incluindo visibilidade individual/em massa, datas, calendário, acordeão
  de respostas e descrição alinhada com o cabeçalho.
- Identificação pública 1.0.2 e build interno superior aos da 1.0.1 e 2.24.79.
- Nenhuma alteração adicional ao esquema de dados ou às funcionalidades.

## [2.24.79] - 2026-10-21 (versão 2026102105)

- Botões Ocultar e Disponibilizar na barra de selecção em massa.
- Aplica a visibilidade nativa a cada inquérito seleccionado, verificando as
  permissões de cada actividade e mantendo as datas e a activação.
- Mostra quantos inquéritos foram alterados e informa eventuais falhas parciais.
- Inclui o alinhamento da descrição com o cabeçalho introduzido na 2.24.78.

## [2.24.78] - 2026-10-21 (versão 2026102104)

- A descrição da actividade passa a usar a mesma largura máxima e centralização
  do cabeçalho e formulário do inquérito, nas páginas de resposta e pré-visualização.
- Mantém a adaptação à largura disponível em ecrãs pequenos.

## [2.24.77] - 2026-10-21 (versão 2026102103)

- Na lista de respostas, abrir uma submissão recolhe automaticamente as outras.
- Mantém os cabeçalhos acessíveis e permite recolher a resposta aberta ao clicar
  novamente no respectivo cabeçalho, tanto nas respostas anónimas como identificadas.
- Usa o acordeão nativo do navegador com compatibilidade por JavaScript,
  preservando a navegação por teclado e sem alterar os dados das respostas.

## [2.24.76] - 2026-10-21 (versão 2026102102)

- Coluna Visibilidade junto ao Estado, com botão Visível/Oculto e acções
  Ocultar/Disponibilizar na tabela, nos cartões e no menu de acções.
- Utiliza a visibilidade nativa do Moodle, exige as permissões de gestão e
  visibilidade da actividade e usa POST com sesskey e estado explícito.
- Inquéritos ocultos deixam de aparecer nos avisos, no Painel e no calendário,
  não bloqueiam estudantes e não aceitam submissões por ligações antigas.
- Datas, respostas, activação e contagens históricas de participação preservadas.
- Alterações feitas na disciplina também invalidam a cache de avisos/bloqueios.

## [2.24.75] - 2026-10-21 (versão 2026102101)

- Datas de abertura e data limite por baixo da actividade na disciplina, usando
  a API nativa de datas do Moodle. A data de bloqueio permanece administrativa.
- Aviso de inquérito indisponível acompanhado pelas datas configuradas, na Web
  e na aplicação móvel; datas também visíveis quando o formulário está aberto.
- Eventos de abertura e encerramento no Calendário, respeitando a visibilidade
  da actividade e os destinatários do inquérito, incluindo inquéritos do site.
- Sincronização ao criar, editar, alterar datas em lote, activar, desactivar,
  duplicar, restaurar e eliminar inquéritos; remoção de eventos duplicados.
- A actualização agenda a criação dos eventos dos inquéritos já existentes;
  o cron deve executar a tarefa de actualização dos eventos do calendário.
- Build superior ao da edição 1.0.1; não há alterações ao esquema de dados.

## [2.24.64] - 2026-10-15 (versão 2026101513)

### Nova página móvel de inquéritos pendentes

- Aplicada a identidade branca e azul ISUTC em toda a página nativa.
- Substituído o alerta vermelho maciço por um aviso branco compacto com sinal
  lateral de urgência.
- Reduzidos espaços, títulos e cartões para melhorar a leitura e navegação.
- Uniformizados progresso, metadados, ícones, estados e botões.
- Os textos críticos passam a ser fornecidos pelo servidor, evitando misturas
  de idiomas causadas pela cache de traduções da aplicação.
- As mensagens de bloqueio configuradas pelo administrador passam a ser usadas
  também nesta página.

## [2.24.63] - 2026-10-15 (versão 2026101512)

### Centralização dos botões no Moodle App

- Centralizado horizontal e verticalmente o texto de todas as ações do popup.
- Aplicada a centralização ao botão Ionic e ao respetivo contentor interno para
  comportamento consistente em Android e iOS.
- Mantida a quebra de linha legível em rótulos extensos.

## [2.24.62] - 2026-10-15 (versão 2026101511)

### Popup branco com identidade visual ISUTC

- Substituído o fundo escuro automático por uma superfície branca permanente.
- Aplicado o azul institucional ISUTC aos títulos, contornos e ação principal.
- Corrigida a cor interna dos textos dos botões no componente Ionic.
- Melhorados contraste, estados de toque, espaçamento e dimensões tácteis.
- Mantida a mesma linguagem visual nos popups da Web e do Moodle App.

## [2.24.61] - 2026-10-15 (versão 2026101510)

### Popups uniformizados na Web e na app

- Removidos os travessões que separavam o inquérito da disciplina nos avisos
  da app; a disciplina passa a ocupar uma segunda linha.
- Unificada a paleta, superfícies, bordas, sombras e ações dos popups Web e App.
- A app deixa de substituir isoladamente as cores do popup pelas cores do tema
  Ionic, mantendo a identidade visual do SIGAQ.
- Incrementadas as versões do código e CSS móveis para renovar a cache da app.

## [2.24.60] - 2026-10-15 (versão 2026101509)

### Refinamento visual do aviso móvel

- O botão que abre a lista de escolha passa a apresentar apenas “Responder”.
- Removidas as maiúsculas forçadas dos botões para melhorar a leitura e
  aproveitar melhor o espaço disponível.
- Ajustadas tipografia, espaçamento, proporção das colunas e altura dos botões.
- Mantida uma área mínima de toque de 48 px e adaptação vertical nos ecrãs
  mais estreitos.
- Incrementada novamente a versão do CSS móvel para impedir reutilização do
  estilo anterior pela aplicação.

## [2.24.59] - 2026-10-15 (versão 2026101508)

### Atualização efetiva do aviso no Moodle App

- O inicializador móvel passa a atualizar as funções do aviso quando o site
  plugin é recarregado, mesmo que a aplicação continue aberta em memória.
- Os interceptores de navegação e eventos continuam a ser instalados apenas
  uma vez, evitando bloqueios duplicados e múltiplos diálogos.
- Com um único inquérito aplicável, o botão abre diretamente esse inquérito;
  com dois ou mais, abre obrigatoriamente a lista para escolha do estudante.
- Incrementada a versão própria do `mobile.css`, obrigando o Moodle App a
  descarregar a estilização do diálogo em vez de reutilizar a cópia anterior.

## [2.24.58] - 2026-10-15 (versão 2026101507)

### Organização visual da gestão de mensagens

- Corrigido o seletor que impedia a aplicação da largura total na página de
  mensagens e notificações.
- A página passa a ocupar a mesma área útil do dashboard, incluindo temas com
  o contentor `main-inner` do Boost e derivados.
- Normalizados cartões, campos, áreas de ajuda e margens do Moodle Forms para
  evitar campos apertados ou desalinhados.
- Os botões “Guardar alterações” e “Cancelar” permanecem lado a lado, com
  largura consistente no computador e adaptação automática no telemóvel.

## [2.24.57] - 2026-10-15 (versão 2026101506)

### Mensagens de bloqueio unificadas entre Web e aplicação móvel

- O aviso de bloqueio da aplicação móvel passa a usar o mesmo título, mensagem
  principal e botão configurados para as páginas Web de bloqueio.
- Os bloqueios de disciplina usam a área “Bloqueio de disciplina: Web e
  aplicação móvel”; o inquérito institucional usa “Bloqueio geral: Web e
  aplicação móvel”.
- Os textos são devolvidos novamente pelo servidor em cada consulta de estado,
  permitindo alterá-los no painel administrativo sem editar código nem
  reinstalar a aplicação.
- Mantidos os textos do pacote de idioma como fallback seguro quando o
  administrador repõe um campo ao valor predefinido.

## [2.24.56] - 2026-10-15 (versão 2026101505)

### Escolha explícita e novo visual do aviso móvel

- Quando há vários inquéritos aplicáveis, o SIGAQ deixa de escolher o primeiro
  automaticamente e abre a página nativa “Pendentes”, onde o estudante decide
  qual pretende responder.
- Quando existe apenas um, o botão continua a abrir diretamente o formulário.
- O diálogo recebeu cabeçalho, cartões numerados, lista rolável, melhor
  contraste e botões lado a lado, respeitando o modo de cores da aplicação.
- O botão principal passa a indicar “Escolher inquérito” quando há mais de uma
  opção e mantém “Responder agora” quando existe uma única opção.

## [2.24.55] - 2026-10-15 (versão 2026101504)

### Lista completa no aviso móvel

- Removido o limite visual de seis itens: o diálogo nativo identifica agora
  todos os inquéritos pendentes ou bloqueadores devolvidos pelo servidor.
- Mantida a codificação segura dos nomes dos inquéritos e respetivos destinos.

## [2.24.54] - 2026-10-15 (versão 2026101503)

### Ações e identificação no aviso móvel

- Corrigida a ação “Responder agora”, que era indevidamente intercetada pelo
  próprio guardião de acesso ao transportar o identificador da disciplina.
- O aviso passa a identificar nominalmente os inquéritos pendentes e os seus
  destinos, com codificação segura dos textos apresentados.
- Adicionado “Responder mais tarde” também ao aviso de bloqueio. A ação fecha
  o aviso, mas não remove o bloqueio quando a respetiva data já foi atingida.
- A navegação para o inquérito ocorre depois de o diálogo nativo ser fechado,
  evitando falhas observadas em algumas versões Android/WebView.
- Corrigido o título do separador móvel, que aparecia como `plugin.mod...`,
  para utilizar corretamente a tradução “Pendentes”.

## [2.24.53] - 2026-10-15 (versão 2026101502)

### Bloqueio móvel em todos os caminhos de abertura da disciplina

- O bloqueio passa a verificar o serviço central de abertura de disciplinas,
  o delegado de formatos e as rotas diretas usadas pela aplicação Moodle.
- A inicialização do aviso foi adicionada aos dois manipuladores móveis para
  não depender da disponibilidade ou abertura do separador “Pendentes”.
- Mantido o princípio de segurança de não bloquear com dados locais antigos:
  a decisão é sempre confirmada no servidor antes de impedir a navegação.

## [2.24.52] - 2026-10-15 (versão 2026101501)

### Aviso e bloqueio de disciplinas na aplicação Moodle

- Adicionado um aviso automático nativo para inquéritos pendentes, com os
  textos configurados pelo administrador e a ação "Responder mais tarde".
- Adicionada uma verificação atualizada no servidor antes de abrir uma
  disciplina no App. Quando a disciplina está bloqueada, o estudante recebe
  o aviso e é encaminhado diretamente para o inquérito responsável.
- Disponibilizados ao App os identificadores das disciplinas bloqueadas e o
  serviço de adiamento do aviso através do serviço móvel oficial.

## [2.24.51] - 2026-10-15 (versão 2026101500)

### Correção definitiva da compilação dos templates móveis

- Removidas expressões com delimitadores Angular do interior dos comentários
  Mustache em `mobile_view` e `mobile_pending`.
- Corrigido o fragmento `}}` que era emitido no início do HTML renderizado e
  interpretado pelo Angular 20 como o fecho inválido de um bloco.
- Restaurada a abertura nativa dos inquéritos e a apresentação da área móvel
  de inquéritos pendentes, incluindo os avisos configurados pelo administrador.
- Adicionados testes de regressão para impedir que os templates móveis voltem
  a produzir chavetas de fecho soltas.
- Atualizada a versão dos manipuladores móveis para renovar a cache da
  aplicação após a instalação.

## [2.24.50] - 2026-10-14 (versão 2026101404)

### Correção do erro genérico do template na aplicação Moodle

- Removida a execução de `buildSurveyAnswers()` durante a criação inicial do
  componente Angular, que podia ocorrer antes de o JavaScript do conteúdo
  estar ligado à página.
- O botão de submissão recebe agora, desde o primeiro render, um objeto de
  parâmetros válido em `CONTENT_OTHERDATA`.
- As respostas atualizam esse objeto apenas quando o estudante altera um
  campo, mantendo a submissão nativa de todos os tipos de pergunta.
- Tornado o JavaScript defensivo perante valores antigos ou dados em cache
  malformados, evitando que uma falha de preparação inutilize toda a página.
- Atualizada a versão dos manipuladores móveis para forçar a renovação do
  conteúdo armazenado pela aplicação depois da instalação.

## [2.24.49] - 2026-10-14 (versão 2026101403)

### Mensagens visíveis e diagnóstico de entrega completo

- A área nativa **Inquéritos pendentes** apresenta agora o título e a
  mensagem configurados pelo administrador, tal como o aviso do navegador.
- Os textos configuráveis são transportados como dados escapados e não como
  código do template, preservando a compatibilidade com o compilador da App.
- O diagnóstico verifica o registo dos três tipos de mensagem, a execução das
  tarefas cron e a quantidade de tarefas pontuais ainda em fila.
- O envio de teste confirma se a mensagem foi realmente gravada no centro de
  notificações do Moodle e lista as dez mensagens SIGAQ mais recentes do
  utilizador, separando falhas internas de problemas do Airnotifier.
- O teste da caixa de notificações continua disponível quando o push ainda
  não está configurado, permitindo diagnosticar cada etapa separadamente.

## [2.24.48] - 2026-10-14 (versão 2026101402)

### Template nativo compatível com o compilador da aplicação

- Substituídas as ligações Angular profundas do formulário por propriedades
  escalares estáveis em `CONTENT_OTHERDATA`.
- O envelope JSON das respostas passa a ser construído apenas quando o
  estudante toca em **Submeter resposta**, preservando todos os tipos de
  pergunta e as seleções de docente/modalidade.
- O HTML formatado da introdução e das descrições deixou de integrar o código
  do template compilado e passa pelo componente seguro `core-format-text`.
- Acrescentados testes de regressão para impedir o retorno de expressões
  `answersjson[index]` que causavam a falha integral do template.
- Atualizada a versão do manipulador móvel para obrigar a aplicação a obter o
  template corrigido depois da atualização e limpeza das caches.

## [2.24.47] - 2026-10-14 (versão 2026101401)

### Correção da aplicação e diagnóstico de notificações push

- Corrigida a exceção `Call to undefined function external_format_text()` ao
  abrir um inquérito na aplicação oficial, usando a API namespaced suportada
  pelo Moodle 4.5 a 5.2.
- O texto curto do push passa a apresentar a mensagem útil em vez de repetir
  o assunto da notificação.
- Acrescentado um deep link explícito para abrir o inquérito diretamente na
  aplicação quando o utilizador toca na notificação.
- Adicionado ao diagnóstico administrativo o estado do Airnotifier, do canal
  Mobile, dos dispositivos do estudante e um envio controlado de teste.

## [2.24.46] - 2026-10-14 (versão 2026101400)

### Inquéritos pendentes e notificações na aplicação Moodle

- Adicionada uma área nativa **Inquéritos Pendentes** à página inicial da
  aplicação oficial, com progresso, prazos e indicação visual de bloqueio.
- Permitida a abertura direta de inquéritos das disciplinas e institucionais,
  incluindo atividades alojadas numa secção oculta da Página inicial.
- Após a submissão, a aplicação apresenta a confirmação e recalcula
  imediatamente a lista de pendências e o estado de acesso.
- Disponibilizado o serviço de pendências ao serviço móvel oficial do Moodle.
- Ativadas notificações push por Airnotifier e ligações diretas ao inquérito
  específico, mantendo o e-mail e as notificações internas existentes.
- Corrigidos os dados de prazo e urgência usados pelos avisos pendentes.
- Mantida a limitação da aplicação oficial: um módulo do servidor não pode
  substituir globalmente o roteador da app; por isso, o bloqueio é indicado e
  aplicado nos pontos controlados pelo Moodle e pelo plugin, não como bloqueio
  absoluto de todas as telas nativas já armazenadas no dispositivo.

## [2.24.45] - 2026-10-13 (versão 2026101309)

### Resposta nativa na aplicação Moodle

- Adicionado um manipulador nativo da atividade para substituir o aviso
  genérico **Abrir no navegador** da aplicação Moodle.
- Os estudantes podem responder dentro da aplicação a todos os tipos de
  pergunta suportados, incluindo a seleção de docentes e modalidades.
- Reutilizadas integralmente as validações de permissão, público, datas,
  anonimato, resposta única e conteúdo existentes no servidor.
- Mantido o acesso restrito aos inquéritos institucionais alojados numa secção
  oculta da página inicial, sem expor outros conteúdos dessa área.
- Criada uma interface Ionic compacta com estados claros de conclusão,
  indisponibilidade e falta de acesso.

## [2.24.44] - 2026-10-13 (versão 2026101308)

### Navegação analítica e auditoria reservada

- Movidos **Resumo**, **Análise**, **Comparações** e **Disciplinas** para a
  navegação principal do SIGAQ Dashboard, eliminando a segunda barra de
  separadores dentro da Visão geral.
- Mantida a troca de secções e a atualização de dados por AJAX, sem recarregar
  toda a página, incluindo a memorização da última secção analítica usada.
- Restringido **Histórico de auditoria** aos administradores gerais do site,
  tanto na navegação como no acesso direto ao endereço da página.
- Removida a permissão de auditoria da matriz atribuível a papéis e limpas as
  antigas atribuições durante a atualização do plugin.

## [2.24.43] - 2026-10-13 (versão 2026101307)

### Departamentos na criação em massa

- Adicionado o filtro **Departamentos** à sequência Período Lectivo,
  Semestre e disciplinas da criação em massa.
- A seleção vazia inclui todos os departamentos aplicáveis; também é possível
  selecionar um ou vários departamentos específicos.
- Os departamentos apresentados são filtrados automaticamente pelo período e
  semestre escolhidos, removendo seleções que deixem de pertencer ao âmbito.
- A criação no conjunto completo considera apenas as disciplinas das
  categorias escolhidas, elimina duplicados e exclui sempre a Página inicial.
- Mantido o inquérito institucional como destino independente, criado somente
  quando o administrador escolhe explicitamente **Página inicial (Site geral)**.

## [2.24.42] - 2026-10-13 (versão 2026101306)

### Confirmação de resposta profissional

- Reestruturada a notificação apresentada depois da submissão, separando
  corretamente o ícone, o título e a mensagem.
- Adicionado ícone de confirmação num bloco visual de sucesso, mantendo o
  alerta nativo do Moodle e o respetivo botão de fechar.
- Melhorados os textos de sucesso para indicar claramente quando a resposta
  foi gravada, quando ainda existem pendências e quando o acesso foi
  restaurado.
- Garantida a apresentação no Painel do utilizador, nas disciplinas e em
  outros destinos, com suporte para tema escuro e ecrãs móveis.

## [2.24.41] - 2026-10-13 (versão 2026101305)

### Avisos e bloqueios mais simples

- Substituído o cadeado do cabeçalho pelo ícone de alerta, tornando o estado
  de atenção mais imediato sem alterar a regra de bloqueio.
- Consolidada a tela bloqueada num único cartão de inquérito, removendo o
  resumo e o cabeçalho de lista que repetiam a mesma informação.
- Alterado o botão do aviso anterior ao bloqueio para **Responder mais tarde**;
  a ação fecha o aviso e mantém a navegação pelo intervalo definido pelo
  administrador.
- No bloqueio institucional efetivo, a ação secundária passa a
  **Terminar sessão**. Não é permitido usar “Responder mais tarde” para
  contornar a restrição geral.
- Mantido **Voltar ao Painel** no bloqueio limitado a uma disciplina, para o
  estudante continuar a utilizar as restantes áreas disponíveis.
- Refinado o comportamento responsivo do cartão e das ações em ecrãs móveis.

## [2.24.40] - 2026-10-13 (versão 2026101304)

### Navegação contextual entre disciplinas e dashboard

- Transformado o nome da disciplina na Gestão de inquéritos num acesso direto
  à respetiva disciplina, no mesmo separador.
- Aplicado o mesmo comportamento à visualização em cartões.
- Adicionada à navegação da disciplina a ação “Voltar ao SIGAQ Dashboard”
  somente quando a disciplina foi aberta a partir do painel e o utilizador
  possui permissão de acesso; o regresso preserva os filtros ativos.
- Preservados o separador e os filtros ativos ao abrir Ver, Pré-visualizar,
  Editar perguntas ou Relatórios a partir do dashboard.
- O botão “Voltar à lista de inquéritos” passa a aparecer apenas quando a
  página foi aberta a partir do dashboard e o utilizador mantém permissão para
  aceder ao painel.
- Removido o caminho artificial para o dashboard quando Relatórios, Ver ou o
  editor de perguntas são abertos diretamente pela disciplina.

## [2.24.39] - 2026-10-13 (versão 2026101303)

### Seleção e eliminação de várias perguntas

- Adicionadas caixas de seleção em cada pergunta ou matriz do construtor.
- Incluídos “Selecionar todas”, contador da seleção e botão “Eliminar
  selecionadas”, ativado apenas quando existem itens selecionados.
- Acrescentada confirmação explícita antes da eliminação, avisando que as
  matrizes Likert e respostas associadas serão removidas por completo.
- Tornada a operação atómica no servidor: em caso de erro, nenhuma das
  perguntas selecionadas fica parcialmente eliminada.
- Registada a eliminação em massa no histórico de auditoria.

## [2.24.38] - 2026-10-13 (versão 2026101302)

### Tela de bloqueio simplificada

- Padronizada a tela de bloqueio de disciplina e do site com o mesmo padrão
  visual compacto dos avisos de inquéritos pendentes.
- Removido o cabeçalho institucional excessivamente grande e reduzida a
  repetição de mensagens.
- Destacados o nome do inquérito, a disciplina ou site de destino e a ação
  direta para responder.
- Reorganizados os botões num rodapé consistente, com comportamento responsivo
  e suporte para modo escuro e redução de movimento.

## [2.24.37] - 2026-10-13 (versão 2026101301)

### Importação de perguntas em XML

- Adicionado `.xml` aos formatos aceites no modal **Importar perguntas**.
- Implementada a leitura segura do formato de exportação da atividade
  Feedback do Moodle, sem acesso a entidades ou recursos externos.
- Convertidas automaticamente escalas de satisfação em matrizes Likert,
  perguntas Sim/Não, escolhas únicas, múltiplas, listas, campos de texto e
  campos numéricos para os tipos equivalentes do SIGAQ.
- Ignorados elementos informativos sem resposta, preservando rótulos curtos
  como títulos de secção.
- Adicionados testes automáticos de conversão e segurança do XML.

## [2.24.36] - 2026-10-13 (versão 2026101300)

### Protecção contra bloqueio institucional antecipado

- Revalidada a data efectiva de início do bloqueio no momento exacto de cada
  tentativa de acesso à plataforma.
- Impedido que um estado antigo guardado em cache bloqueie estudantes quando
  a data de início do bloqueio ainda está no futuro.
- Mantidos os avisos e lembretes durante o período aberto, sem restringir o
  acesso antes da data configurada.
- Adicionado teste automático para alterações da data de bloqueio com estado
  anterior ainda presente em cache.

## [2.24.35] - 2026-10-01 (versão 2026100107)

### Permissões granulares das ações do painel

- Separadas as permissões para ver perguntas, criar, editar rapidamente,
  duplicar, reenviar lembretes, ativar/desativar, bloquear/desbloquear,
  ajustar datas, apagar e gerir mensagens.
- Mantidas independentes as permissões já existentes para ver o inquérito,
  editar perguntas, consultar relatórios, exportar e ver a auditoria.
- Aplicadas as verificações no servidor em cada endpoint, além da visibilidade
  condicional dos respetivos botões e menus.
- Preservado automaticamente o acesso dos papéis que utilizavam a antiga
  permissão geral de gestão, sem ampliar o acesso dos restantes papéis.

## [2.24.34] - 2026-10-01 (versão 2026100106)

### Cabeçalho da coluna de pré-visualização

- Adicionado o texto **Pré-visualizar** no cabeçalho da coluna para tornar a
  ação imediatamente compreensível.
- Mantido apenas o ícone em cada linha, com tooltip e nome acessível para
  leitores de ecrã.

## [2.24.33] - 2026-10-01 (versão 2026100105)

### Pré-visualização compacta na Gestão de inquéritos

- Criação e gestão centralizada de inquéritos para disciplinas e para toda a
  instituição.
- Construtor de perguntas com múltiplos tipos, incluindo matrizes Likert e
  seleção contextual de docentes.
- Regras de obrigatoriedade, avisos, lembretes e bloqueio temporário de acesso
  até à submissão dos inquéritos pendentes.
- Dashboard administrativo com filtros, indicadores, gráficos, comparações,
  relatórios e exportações em Excel, CSV, PDF e impressão.
- Perfis e permissões configuráveis, incluindo o perfil somente de leitura
  para equipas de Qualidade e o histórico de auditoria das ações de gestão.
- Pré-visualização segura do formulário por utilizadores autorizados, sem
  guardar respostas nem alterar participação, conclusão ou bloqueios.
- Coluna compacta de pré-visualização na Gestão de inquéritos, apresentada
  apenas a utilizadores autorizados e sem duplicar a ação no menu contextual.
- Configuração das mensagens apresentadas aos estudantes e dos contactos de
  suporte institucional.
- Compatibilidade declarada com Moodle 4.5 a 5.2, incluindo instalação,
  atualização, backup e restauro da atividade.
- Documentação pública, política de suporte, informações de privacidade,
  segurança, licença e avisos de componentes de terceiros.

## Histórico de desenvolvimento

As entradas abaixo documentam as compilações anteriores do plugin.

## [2.24.31] - 2026-10-01 (versão 2026100103)

### Contactos públicos do mantenedor

- Adicionados o e-mail `joaquimmulima.ab@gmail.com` e o contacto de telefone e
  WhatsApp `+258 84 200 8122` à documentação pública.
- Diferenciados os contactos do mantenedor dos contactos institucionais que
  cada instalação configura para os seus estudantes e colaboradores.
- Definido o e-mail como canal privado alternativo para relatórios de
  segurança, evitando a divulgação pública de vulnerabilidades.

## [2.24.30] - 2026-10-01 (versão 2026100102)

### Documentação pública internacional

- Adicionado `README.md` público em inglês, com descrição do produto,
  funcionalidades, requisitos, instalação, limitações, privacidade e licença.
- Adicionados `SUPPORT.md`, `SECURITY.md` e `CONTRIBUTING.md` para suporte,
  divulgação responsável de vulnerabilidades e contribuições externas.
- Adicionado um índice público da documentação e guias em inglês para
  instalação, administração, utilização, privacidade e testes.
- Mantidos os manuais completos em português para administradores, docentes e
  estudantes.
- Registado que o SIGAQ Dashboard é um produto independente de Joaquim Pascoal
  Mulima Júnior e não pertence às instituições onde é testado ou instalado.

## [2.24.29] - 2026-10-01 (versão 2026100101)

### Tabela de disciplinas simplificada

- A tab **Disciplinas/Courses** apresenta somente Disciplina/Course,
  Inquéritos/Surveys e Participação/Participation.
- O nome da disciplina permanece clicável e abre a lista dos respetivos
  inquéritos já filtrada.
- Removidas da tabela as colunas de respostas, satisfação e ações.

## [2.24.28] - 2026-10-01 (versão 2026100100)

### Cursos com indicadores consolidados

- A tab **Disciplinas/Courses** apresenta todas as disciplinas abrangidas
  pelos filtros atuais, mesmo quando existe apenas uma.
- Cada disciplina apresenta número de inquéritos, respostas face ao público,
  participação e satisfação média consolidada.
- O nome da disciplina e o botão de consulta abrem a Gestão de inquéritos já
  filtrada para a disciplina escolhida.
- Mantidos os filtros de período, categoria, ano, estado e datas durante a
  passagem para a lista de inquéritos.

## [2.24.27] - 2026-09-30 (versão 2026093016)

### Visão geral organizada em tabs

- A Visão geral passa a separar Resumo, Análise, Comparações e Disciplinas
  em tabs, reduzindo a extensão e a densidade da página.
- A área de Comparações passa a alternar entre Gráfico e Tabela detalhada,
  usando toda a largura disponível e evitando o corte das colunas.
- A tab selecionada é preservada quando os filtros atualizam o dashboard por
  AJAX, e os gráficos recalculam o tamanho ao voltarem a ficar visíveis.
- Removidos os travessões longos de todo o plugin e uniformizados os
  separadores e indicadores sem dados apresentados no ecrã e nas exportações.

## [2.24.26] - 2026-09-30 (versão 2026093015)

### Filtros por disciplina e inquérito com análise online

- O filtro de disciplina passa a listar apenas disciplinas que possuem
  inquéritos, eliminando seleções vazias ou sem resultados.
- Adicionado o filtro **Inquérito**, dependente do período, categoria,
  disciplina, docente, estado e datas selecionados.
- Seleções antigas incompatíveis são corrigidas automaticamente no servidor,
  incluindo preferências guardadas, URLs partilhados e utilização sem JavaScript.
- Ao selecionar um inquérito, o dashboard apresenta participação, respostas,
  público e número de perguntas, com acesso direto à análise completa,
  catálogo de perguntas e navegador de respostas.
- O comparador passa também a permitir comparação por inquérito e fornece
  ligações diretas para os respetivos relatórios online.

## [2.24.25] - 2026-09-30 (versão 2026093014)

### Comparador filtrável e identidade final

- O plugin e o painel administrativo passam a chamar-se **SIGAQ Dashboard**.
- A atividade chama-se **Inquérito** em português e **Survey** em inglês,
  mantendo os plurais **Inquéritos** e **Surveys**.
- Os gráficos estáticos de comparação foram substituídos por um comparador
  interativo com filtros por dimensão, indicador, ordenação e quantidade.
- Podem ser comparadas disciplinas, docentes ou anos através da satisfação
  média, participação, respostas ou número de inquéritos.
- Adicionados resumo do melhor e menor resultado, diferença, gráfico
  horizontal com nomes completos e tabela de ranking com valores exatos.

## [2.24.24] - 2026-09-30 (versão 2026093013)

### Nome SIGAQ e acesso visível ao painel

- O nome público do plugin passa de **Ausculta** para **SIGAQ**, sem alterar o
  componente técnico, tabelas, configurações, respostas ou permissões.
- Adicionado **Painel do SIGAQ** à navegação principal do Moodle para
  qualquer utilizador com a permissão `mod/satisfactionsurvey:viewdashboard`.
- O acesso passa a depender exclusivamente da permissão atribuída, e não de o
  utilizador ser gestor ou administrador do site.
- Utilizadores sem a permissão não veem o item; a página mantém a validação da
  capability no servidor como proteção adicional.

## [2.24.23] - 2026-09-30 (versão 2026093012)

### Exportação da Visão geral

- Adicionado o botão **Descarregar Excel** diretamente nos filtros da Visão
  geral, exportando apenas os inquéritos abrangidos pela seleção atual.
- Adicionado o botão **Imprimir / PDF**, que abre a impressão do navegador e
  permite guardar o dashboard visível em PDF com indicadores e gráficos.
- A exportação só inclui atividades em que o utilizador possui a permissão de
  exportar, respeitando o modelo de permissões do Moodle.
- Criado um estilo de impressão limpo, sem navegação, filtros ou botões, com
  cartões e gráficos protegidos contra quebras inadequadas entre páginas.

## [2.24.22] - 2026-09-30 (versão 2026093011)

### Cores semânticas dos estados

- O estado **Bloqueado** passa a ser apresentado a vermelho no gráfico de
  distribuição por estado.
- Definidas cores estáveis para todos os estados: rascunho a cinzento, ativo a
  verde, bloqueado a vermelho e encerrado em cinzento-escuro.
- O componente central de gráficos passa a aceitar paletas específicas por
  conjunto de dados, evitando que o significado das cores mude com os filtros.

## [2.24.21] - 2026-09-30 (versão 2026093010)

### Contraste global dos gráficos

- Corrigida a deteção do tema que aplicava texto claro quando o Moodle ainda
  apresentava cartões com fundo branco.
- Legendas, eixos, escalas e grelhas passam a usar cores de alto contraste em
  todas as áreas que reutilizam o componente central de gráficos.
- Mantido o suporte ao modo escuro real do Moodle, com texto claro e grelhas
  reforçadas apenas quando a página está efetivamente em tema escuro.
- Aumentados ligeiramente o peso e o tamanho das legendas e dos rótulos dos
  eixos para melhorar a leitura no dashboard, nos relatórios e nas exportações.

## [2.24.20] - 2026-09-30 (versão 2026093009)

### Visão geral analítica e filtrável

- A barra completa de filtros passa a estar disponível diretamente na
  **Visão geral**, mantendo o utilizador na mesma aba.
- Indicadores, gráficos, comparações, tabela por disciplina e lista de atenção
  atualizam por AJAX, sem recarregar a página Moodle.
- Adicionados gráficos de conclusão global, níveis de participação e âmbito
  dos inquéritos, além dos gráficos de estado, disciplinas e evolução diária.
- Os gráficos passam a usar duas colunas amplas, com cartões maiores e títulos
  explicativos para melhorar a leitura de rótulos e valores.
- O gráfico temporal e os inquéritos que exigem atenção foram agrupados numa
  área de destaque responsiva.

## [2.24.19] - 2026-09-30 (versão 2026093008)

### Perfil Qualidade simplificado

- O papel dedicado passa a chamar-se apenas **Qualidade**, mantendo o mesmo
  identificador interno e todas as atribuições existentes.
- Reorganizada a área de utilizadores em três blocos: resumo do perfil,
  atribuição de utilizadores e membros atuais.
- Melhorada a hierarquia visual, os estados permitidos/restritos, o contador
  de membros, a tabela e a apresentação em dispositivos móveis.

## [2.24.18] - 2026-09-30 (versão 2026093007)

### Regresso à lista de inquéritos

- Adicionado o botão **Voltar à lista de inquéritos** no cabeçalho dos
  relatórios individuais.
- O botão abre diretamente a aba **Gestão de inquéritos** do Painel do
  Ausculta e só é apresentado a utilizadores com a permissão
  `mod/satisfactionsurvey:viewdashboard`.

## [2.24.17] - 2026-09-30 (versão 2026093006)

### Relatórios completos para o perfil Qualidade

- Corrigido o `requireloginerror` ao carregar os gráficos de um inquérito cuja
  disciplina não possui inscrição do utilizador da Qualidade.
- A autenticação dos pedidos assíncronos passa a ser validada globalmente,
  mantendo obrigatória a permissão específica de visualizar ou exportar o
  relatório no contexto do respetivo inquérito.
- Corrigido o mesmo controlo no envio temporário das imagens dos gráficos para
  a exportação PDF.

## [2.24.16] - 2026-09-30 (versão 2026093005)

### Correção da lista de papéis configurados

- Corrigido o formato dos atributos HTML nas listas recolhíveis de permissões
  atribuídas e bloqueadas.
- A secção **Papéis com permissões do Ausculta** volta a ser apresentada sem
  interromper a página com uma exceção do `html_writer`.

## [2.24.15] - 2026-09-30 (versão 2026093004)

### Permissões diretas e visão geral dos papéis

- Removidos os botões globais de aplicar configuração e remover todas as
  alterações do papel.
- Depois de selecionar o papel, cada funcionalidade pode ser diretamente
  **atribuída**, **removida** ou **bloqueada** na respetiva linha.
- Adicionada a secção **Papéis com permissões do Ausculta**, com todos os
  papéis configurados, contagem e detalhe recolhível das permissões atribuídas
  e bloqueadas, além de acesso direto à configuração de cada papel.

## [2.24.14] - 2026-09-30 (versão 2026093003)

### Gestão de permissões reorganizada

- Separadas em abas as tarefas **Utilizadores da Qualidade** e **Papéis
  existentes**, evitando misturar atribuição de utilizadores com configuração
  de papéis.
- Removidos da matriz os identificadores técnicos das capabilities; ficam
  visíveis apenas os nomes funcionais e o estado da permissão.
- Adicionado o botão **Remover alterações deste papel**, que elimina todas as
  permissões do Ausculta definidas diretamente no papel selecionado, sem
  alterar permissões herdadas de outros contextos.
- Aplicar a configuração recomendada a um papel existente e remover as suas
  alterações exigem confirmação explícita e ficam registados na auditoria.
- Simplificada a lista de utilizadores da Qualidade para nome, e-mail e ação
  de remoção.

## [2.24.13] - 2026-09-30 (versão 2026093002)

### Interface de exportação simplificada

- Removido para todos os perfis o botão global `Excel (.xlsx)` do cabeçalho da
  gestão de inquéritos.
- A exportação permanece disponível depois de selecionar os inquéritos
  pretendidos e no menu de opções de cada inquérito.
- A gestão de permissões permite selecionar qualquer papel Moodle existente,
  aplicar-lhe o conjunto recomendado para a equipa de Qualidade e ajustar
  individualmente todas as funcionalidades do Ausculta.
- O papel selecionado é preservado depois de guardar e todas as mudanças são
  registadas na auditoria com o papel e as permissões alteradas.
- É apresentado um aviso de impacto antes da edição de papéis partilhados com
  outros utilizadores; a página continua exclusiva dos administradores gerais.

## [2.24.12] - 2026-09-30 (versão 2026093001)

### Exportação seletiva para o perfil Qualidade

- Utilizadores somente leitura com a capacidade de exportar passam a ver as
  caixas de seleção na tabela de inquéritos.
- A barra de seleção mostra apenas Excel, CSV e PDF quando o utilizador não
  possui permissão para gerir inquéritos.
- Inquéritos sem permissão efetiva de exportação apresentam a seleção
  desativada e não podem ser incluídos no ficheiro.
- A exportação selecionada passa diretamente pelo endpoint que verifica a
  capacidade de exportação em cada atividade, sem exigir permissão de gestão.

## [2.24.11] - 2026-09-30 (versão 2026093000)

### Dashboard mais rápido e atualização por aba

- O servidor passa a construir apenas a aba atualmente aberta: Visão geral,
  Gestão de inquéritos ou Histórico de auditoria.
- A troca de aba continua a obter dados atuais por AJAX, sem recarregar a
  página Moodle completa.
- Consultas de inquéritos filtrados, totais de conclusões, público convidado
  e resumo por disciplina são reutilizadas durante o mesmo pedido.
- Os docentes são carregados uma vez por disciplina, mesmo quando existem
  vários inquéritos associados à mesma disciplina.
- A versão AMD distribuída foi sincronizada com o código fonte para incluir
  as correções mais recentes de atualização e acessibilidade.

## [2.24.10]: 2026-09-29 (versão 2026092908)

### Lista de atribuições exclusiva do perfil Qualidade

- A página deixa de misturar utilizadores que recebem capacidades através de
  papéis gerais do Moodle, como Coordenador, Gestor ou Técnico Átrio.
- A lista administrativa mostra apenas quem recebeu diretamente o perfil
  **Qualidade Ausculta**, juntamente com as funcionalidades atualmente
  permitidas nesse perfil e a ação para removê-lo.
- As permissões normais dos restantes papéis continuam ativas para o
  funcionamento da atividade, mas não aparecem como atribuições feitas pelo
  perfil Qualidade.
- Os travessões foram retirados dos textos apresentados pelo plugin. Um papel
  criado anteriormente como “Qualidade - Ausculta” é corrigido automaticamente
  para “Qualidade Ausculta” quando a página de permissões é aberta.

## [2.24.9] - 2026-09-29 (versão 2026092907)

### Perfil Qualidade atribuído diretamente a utilizadores

- O administrador pesquisa e seleciona diretamente uma ou várias pessoas na
  página de permissões, sem escolher nem editar um papel existente do Moodle.
- O plugin cria automaticamente o papel de sistema **Qualidade - Ausculta**,
  aplica o perfil inicial somente leitura e mantém os restantes papéis de cada
  utilizador inalterados.
- A mesma página lista todas as pessoas que receberam o perfil e permite
  removê-lo individualmente; atribuições e remoções ficam na auditoria.
- A matriz avançada deixa de alterar todos os papéis do Moodle e passa a
  configurar apenas as funcionalidades do perfil dedicado, com as opções
  permitir, impedir ou herdar/sem acesso.
- O seletor pesquisável nativo do Moodle evita carregar a lista completa de
  utilizadores e mantém o fluxo utilizável em instalações de grande dimensão.

## [2.24.8] - 2026-09-29 (versão 2026092906)

### Permissões funcionais e equipa de Qualidade

- A página **Permissões do Ausculta** continua acessível exclusivamente aos
  administradores gerais do site e passa a permitir configurar separadamente
  consulta do painel, relatórios, exportações, auditoria e gestão.
- O novo perfil rápido **Qualidade - somente leitura** concede consulta,
  relatórios e exportações, impedindo criação, edição, cópia, movimentação,
  ativação, bloqueio e eliminação de inquéritos.
- Qualquer utilizador pode receber estas permissões através de um papel de
  sistema adicional, sem alterar o seu papel principal nas disciplinas.
- Uma nova tabela paginada mostra ao administrador todos os utilizadores
  atribuídos a papéis com acesso ao Ausculta, o respetivo papel e as
  funcionalidades concedidas.
- Ações e ligações são agora ocultadas de acordo com a capacidade efetiva e
  continuam protegidas no servidor; utilizadores somente leitura veem um
  aviso claro no painel.
- A pré-visualização de perguntas e a exportação em massa passam a aceitar
  papéis somente leitura devidamente autorizados, sem exigir a capacidade de
  gerir inquéritos.

## [2.24.7] - 2026-09-29 (versão 2026092905)

### Contactos de suporte no inquérito

- O administrador pode configurar telefone, e-mail e WhatsApp no novo separador
  **Suporte** de **Gerir Mensagens e Notificações** ou nas definições gerais do
  plugin.
- Quando a pergunta de docente não encontra um docente elegível, o estudante
  recebe uma área de ajuda com ações diretas apenas para os canais que tenham
  sido configurados.
- Os endereços são validados e escapados; o telefone é normalizado para
  chamada e o WhatsApp para uma ligação `wa.me` com indicativo internacional.
- Se nenhum contacto estiver configurado, mantém-se somente o aviso anterior,
  sem botões vazios ou ligações inválidas.

## [2.24.6] - 2026-09-29 (versão 2026092904)

### Importação CSV de matrizes Likert

- O construtor central passa a ler registos CSV completos, respeitando aspas,
  vírgulas, ponto e vírgula, tabulações e quebras de linha dentro das células.
- O formato completo exportado pelo próprio plugin (`qtype`, `name`,
  `option_values`, `option_labels`, `config_json`, entre outros) é agora
  compatível com **Criar inquérito** e **Criar em massa**.
- Mantém-se a compatibilidade com o modelo CSV compacto anterior em português
  e inglês.
- Valores e rótulos das opções, secção, descrição e identificador da matriz
  Likert são preservados. Um ficheiro com 12 afirmações cria 12 perguntas, e
  não uma pergunta por cada linha interna das opções.

## [2.24.5] - 2026-09-29 (versão 2026092903)

### Destino institucional na criação individual

- **Criar inquérito** permite agora escolher entre **Uma disciplina** e
  **Página inicial - Site geral**.
- Ao escolher uma disciplina, continua a ser aceite exatamente uma disciplina;
  ao escolher a Página inicial, o selector de disciplina é ocultado e é criada
  uma única atividade institucional.
- A criação institucional mantém o bloqueio geral, a exclusão de docentes e
  gestores e o acesso direto ao inquérito mesmo com a Página inicial oculta.
- A seleção do destino é normalizada no servidor e não aceita valores
  manipulados fora das duas opções suportadas.

## [2.24.4] - 2026-09-29 (versão 2026092902)

### Criação individual no painel central

- A Gestão de inquéritos passa a apresentar **Criar inquérito** e **Criar em
  massa** como ações separadas.
- A criação individual reutiliza o mesmo construtor de perguntas, datas,
  anonimato, rascunhos e regras de bloqueio, mas permite selecionar exatamente
  uma disciplina.
- O limite de uma disciplina é validado no servidor e o destino individual
  não pode ser transformado num Site geral através de um pedido alterado.
- Depois da criação individual, o administrador pode abrir diretamente o novo
  inquérito ou regressar ao painel.
- O histórico de auditoria distingue criação individual de criação em massa.

## [2.24.3] - 2026-09-29 (versão 2026092901)

### Resposta institucional com a Página inicial oculta

- O estudante pode abrir e submeter diretamente um inquérito institucional
  mesmo quando a atividade ou a respetiva secção da Página inicial está
  oculta no Moodle.
- A exceção aplica-se apenas aos ecrãs dedicados de resposta e rascunho do
  inquérito institucional; não torna a atividade visível na Página inicial
  nem concede acesso a qualquer outro conteúdo oculto.
- Permanecem obrigatórias a autenticação, a capability institucional, a
  pertença ao público elegível, o período de resposta e toda a validação do
  formulário no servidor.
- Os inquéritos de disciplinas continuam a respeitar integralmente a
  visibilidade normal das atividades no Moodle.

## [2.24.2] - 2026-09-29 (versão 2026092900)

### Seleção inteligente do docente da disciplina

- Quando apenas um docente é elegível para a turma do estudante, o docente é
  identificado automaticamente e apresentado como uma escolha não editável.
- Nesse cenário não é solicitado nem apresentado se o docente leciona Teoria,
  Práticas ou ambas; a resposta e os relatórios guardam apenas o docente.
- Quando existem dois ou mais docentes elegíveis, o estudante pode selecionar
  um ou vários, até ao limite de três, mantendo a modalidade por docente.
- A seleção automática é novamente imposta no servidor, impedindo que scripts
  desativados, rascunhos antigos ou pedidos alterados removam o único docente.
- A pré-visualização, o progresso, os rascunhos, os relatórios e as exportações
  foram adaptados ao novo comportamento.

## [2.24.1] - 2026-09-28 (versão 2026092808)

### Exclusão de docentes e gestores do inquérito institucional

- Docentes, docentes sem edição, gestores e administradores do site deixam de
  pertencer ao público dos inquéritos publicados na Página inicial.
- A identificação de pessoal usa os arquétipos padrão dos papéis Moodle e não
  depende de nomes traduzidos ou nomes abreviados personalizados.
- A exclusão é aplicada centralmente a avisos popup, mensagens, lista de
  pendências, bloqueio global, estatísticas e denominadores de participação.
- Os formulários, rascunhos AJAX e serviços web também rejeitam uma submissão
  direta de pessoal, impedindo contornar a regra através de uma URL ou API.
- Os inquéritos normais de uma disciplina mantêm o respetivo público e regras;
  esta alteração aplica-se exclusivamente ao âmbito institucional.

## [2.24.0] - 2026-09-28 (versão 2026092807)

### Inquéritos institucionais para todo o site

- A criação em massa permite escolher entre **Disciplinas** e **Página
  inicial - Site geral**, reutilizando o mesmo construtor de perguntas,
  datas, anonimato, notificações e relatórios.
- Um inquérito colocado na Página inicial convida todos os utilizadores
  autenticados, ativos e autorizados, sem exigir inscrição numa disciplina.
- Quando chega a data de bloqueio, o acesso normal a todo o Moodle é
  suspenso. O botão principal abre diretamente o inquérito que está a
  bloquear; **Cancelar e terminar sessão** encerra a sessão com segurança.
- Após a submissão, o estudante segue diretamente para outro inquérito
  institucional que também esteja efetivamente a bloquear. Se não existir,
  o acesso ao Moodle é restaurado imediatamente; inquéritos com bloqueio
  futuro continuam apenas na lista de pendências.
- Um inquérito institucional encerrado nunca mantém o site bloqueado sem uma
  forma de resposta, mesmo se a política de bloqueio pós-encerramento estiver
  ativa para disciplinas.
- Uma atividade institucional ainda sem perguntas não gera pendência,
  notificação nem bloqueio global, evitando um bloqueio impossível de
  resolver durante a configuração.
- Administradores principais do site permanecem isentos do bloqueio global,
  garantindo uma via de recuperação em caso de configuração incorreta.
- A duplicação de inquéritos aceita a Página inicial como destino e os
  filtros, indicadores, notificações, Excel/PDF e análises reconhecem o novo
  âmbito institucional.
- Adicionada a capability de sistema
  `mod/satisfactionsurvey:submitglobal`, atribuída por predefinição ao papel
  de utilizador autenticado e passível de gestão pelas permissões do Moodle.
- A página **Gerir Mensagens e Notificações** inclui o novo separador
  **Bloqueio geral**, permitindo personalizar todos os textos e botões dessa
  página sem alterar o código ou o pacote de idioma.
- Os serviços web de submissão e de rascunho aceitam o novo âmbito mediante
  a capability institucional, mantendo as restantes regras de validação.
- Adicionados testes automatizados para público global, bloqueio por data,
  desbloqueio, isenção administrativa e duplicação para a Página inicial.

## [2.23.6] - 2026-09-28 (versão 2026092806)

### Botão de submissão com estado visual inequívoco

- O botão **Submeter resposta** deixa de depender da cor principal do tema,
  que podia ser demasiado clara e fazê-lo parecer inativo.
- O estado ativo utiliza uma cor institucional de alto contraste, texto branco
  em negrito, sombra, realce ao passar o cursor e foco visível por teclado.
- O estado realmente desativado permanece cinzento e sem sombra, ficando
  visualmente distinto da ação disponível.
- O seletor foi restringido à ação principal, preservando o estilo secundário
  do botão **Cancelar**.

## [2.23.5] - 2026-09-28 (versão 2026092805)

### Resposta direta a partir da disciplina bloqueada

- O botão da página de disciplina bloqueada abre diretamente o primeiro
  inquérito pendente pertencente àquela disciplina, sem passar pela lista
  geral de pendências.
- Se a disciplina possuir mais de um inquérito pendente, depois da submissão
  é aberto diretamente o próximo inquérito da mesma disciplina.
- Quando todos os inquéritos dessa disciplina forem concluídos, o estudante
  regressa à disciplina, mesmo que tenha pendências noutras disciplinas.
- A lista geral de inquéritos continua a ser usada nos fluxos iniciados no
  Painel do utilizador e em **Minhas disciplinas**.

## [2.23.4] - 2026-09-28 (versão 2026092804)

### Ações próprias em cada separador de mensagens

- Cada separador de **Gerir Mensagens e Notificações** passa a terminar com
  os seus próprios botões **Guardar alterações** e **Cancelar**.
- Os dois botões são apresentados lado a lado em computadores e dispositivos
  móveis, sem sobreposição nem empilhamento vertical.
- Removida a barra de ações única e fixa que ficava separada do conteúdo em
  edição.

## [2.23.3] - 2026-09-28 (versão 2026092803)

### Ação “Lembrar mais tarde” simplificada

- O botão do popup passa a mostrar apenas **Lembrar mais tarde**, sem revelar
  ao estudante o intervalo definido pelo administrador.
- O tempo configurado continua a controlar internamente quando o aviso volta
  a aparecer, incluindo quando a janela é fechada pelo X.
- A ajuda no painel administrativo esclarece que o intervalo não é apresentado
  aos estudantes.

## [2.23.2] - 2026-09-28 (versão 2026092802)

### Página de inquéritos pendentes

- Removidas da tabela do estudante as colunas **Data de abertura**, **Data de
  encerramento** e **Data de bloqueio**.
- Redistribuído o espaço da tabela entre a disciplina, a designação do
  inquérito e a ação de resposta, melhorando a leitura em ecrãs largos.
- As datas continuam disponíveis no formulário de configuração, na página de
  resposta e no calendário do Moodle.

## [2.23.1] - 2026-09-28 (versão 2026092801)

### Licenciamento e autoria

- Adicionada ao pacote a licença GNU GPL v3 integral.
- Substituída a autoria genérica pelo titular Joaquim Pascoal Mulima Júnior.
- Documentada a origem, licença MIT, dependência incorporada e reprodução do
  bundle Chart.js 4.4.9.
- Corrigido o cabeçalho GPL e o PHPDoc em `db/upgrade.php`.

### Isolamento visual

- Todos os estilos das páginas do plugin foram limitados ao contexto
  `body.path-mod-satisfactionsurvey`, evitando colisões com temas e outros
  plugins do Moodle.
- Os estilos do popup continuam disponíveis globalmente, mas apenas sob as
  classes exclusivas `mod-satisfactionsurvey-modal` e
  `mod-satisfactionsurvey-pending-modal`.

### Serviços web

- O serviço externo opcional continua desativado por predefinição e passa a
  aceitar apenas utilizadores explicitamente autorizados pelo administrador.
- Documentado o processo seguro de ativação, atribuição de utilizadores,
  capabilities e tokens, sem afetar as chamadas AJAX internas do plugin.
- Corrigidas na documentação a contagem de tabelas instaladas e a faixa de
  versões Moodle declarada pelo plugin.

### Segurança das ações

- A reposição das preferências de filtros do painel exige agora uma chave de
  sessão Moodle válida, protegendo também o modo de contingência sem
  JavaScript contra pedidos forjados (CSRF).
- Confirmado que as submissões pelo formulário e pelo serviço externo usam o
  mesmo serviço de domínio e respeitam datas, público-alvo, resposta única,
  validação das perguntas e limitação de taxa.
- O carregamento temporário de gráficos para PDF valida agora a assinatura
  PNG completa, o tipo real, as dimensões e o total de píxeis, reduzindo o
  risco de ficheiros falsificados e imagens de descompressão excessiva.

### Integração contínua

- Adicionado um fluxo GitHub Actions baseado no `moodle-plugin-ci` 4 para
  Moodle 4.5, 5.0, 5.1 e 5.2, PHP 8.2-8.4, MariaDB e PostgreSQL.
- O fluxo executa lint, padrões Moodle, PHPDoc, validação estrutural,
  savepoints, Mustache, JavaScript/CSS, PHPUnit e Behat.
- Falhas de Behat preservam capturas e diagnósticos como artefactos, e a
  documentação passou a refletir as 31 classes PHPUnit existentes.

### Conformidade dos ficheiros

- Uniformizados os cabeçalhos GPL incompletos encontrados em onze ficheiros
  PHP recentes.
- Acrescentados os identificadores `@package`, `@copyright` e `@license` em
  classes e testes que ainda não continham o PHPDoc completo.
- A pré-verificação local confirma agora o boilerplate GPL e os metadados de
  autoria em todos os 175 ficheiros PHP do plugin.

### Privacidade e dados pessoais

- Completado o inventário da Privacy API para as oito tabelas que contêm
  dados pessoais ou dados relacionados, incluindo datas e relações de
  contexto entre inquérito, resposta, pergunta, conclusão e rascunho.
- A preferência legada de verificação do popup passa a ser declarada,
  exportada e eliminada juntamente com as preferências atuais.
- As capturas temporárias dos gráficos passam a identificar o respetivo
  contexto e proprietário, a integrar a exportação de dados e a ser apagadas
  tanto por utilizador como pela expiração integral do contexto.
- As capturas são agora eliminadas imediatamente ao terminar a montagem do
  PDF; a tarefa diária de manutenção remove qualquer ficheiro com mais de
  24 horas que tenha ficado para trás devido a um pedido interrompido.
- As seleções feitas nas perguntas do tipo **Docente** passam a ser tratadas
  como dados pessoais sobre o docente selecionado, mesmo em respostas
  anónimas: são descobertas, exportadas sem revelar o respondente e removidas
  seletivamente nos pedidos de apagamento, incluindo seleções ainda presentes
  em rascunhos provisórios no servidor.
- Removida a declaração redundante do subsistema de mensagens: de acordo com
  o contrato da Privacy API do Moodle, as mensagens enviadas passam a ser
  propriedade do componente central de mensagens.
- A pseudonimização da auditoria passa a remover também o endereço IP do
  autor e referências `objectid` ao utilizador, evitando que o registo
  continue identificável depois de o `userid` ser substituído por zero.
- Acrescentados testes de regressão para ficheiros temporários, seleção de
  docentes em respostas anónimas e preferências legadas.

### Backup, restauro, duplicação e eliminação

- Os rascunhos guardados no servidor passam a acompanhar backups que incluem
  dados de utilizador, com remapeamento do proprietário e das perguntas.
- Respostas e rascunhos do tipo **Docente** remapeiam também os ids de
  utilizador guardados dentro do JSON; referências sem correspondência são
  removidas e respostas órfãs deixam de poder ser criadas no restauro.
- Categoria e unidade curricular são sempre obtidas da disciplina de destino,
  em vez de reutilizar ids ou nomes da origem.
- Links internos presentes na descrição e ajuda das perguntas são descodificados
  para os novos ids, e as caches afetadas são invalidadas após o restauro.
- A duplicação em massa escolhe o docente da disciplina de destino pela
  capacidade `mod/satisfactionsurvey:bereviewed` (incluindo funções Moodle
  personalizadas), preserva o nome bruto, copia os ficheiros incorporados na
  descrição e continua sem copiar respostas ou participação.
- A eliminação de uma atividade passa a emitir o evento Moodle de eliminação
  com o snapshot do registo, depois de remover transacionalmente os seus dados.
- A eliminação de uma pergunta remove também a respetiva chave dos rascunhos
  provisórios, sem apagar as restantes respostas ainda não submetidas.
- Ampliados os testes de backup/restauro e duplicação para cobrir estas
  referências, metadados, rascunhos e ficheiros.

### Esquema, atualização e desinstalação

- Alargado `courseunit` de 255 para 1333 caracteres, acompanhando o limite
  atual de `course.fullname` e evitando falhas ao criar, restaurar ou duplicar
  inquéritos em disciplinas com nomes extensos.
- Removidos do XMLDB os índices `status` e `useridx`, já cobertos pelo índice
  composto e pela chave estrangeira correspondentes; a relação única da
  tabela de adiamentos passa a usar diretamente `foreign-unique`.
- Acrescentado o savepoint `2026092800`, com alteração portátil do campo,
  remoção condicionada do índice isolado de estado e preservação das
  configurações existentes.
- A instalação define também os valores iniciais de fuso horário e recolha de
  IP na auditoria, ambos seguros e desativados por predefinição.
- A desinstalação escapa os caracteres especiais do prefixo SQL antes de
  remover preferências, evitando atingir componentes com nomes semelhantes,
  e passa a purgar também a cache de sessão `pendinglist`.
- Adicionados testes de ciclo de vida para valores de instalação, limpeza de
  preferências/caches e persistência de nomes de disciplina com mais de 255
  caracteres.

### Eventos, tarefas e notificações

- Inquéritos agendados passam a enviar o aviso de **novo inquérito** quando
  entram efetivamente no estado aberto; a mesma regra aplica-se a alterações
  de data e a ativações feitas pelo administrador.
- A fila de avisos usa a deduplicação das tarefas ad hoc do Moodle, evitando
  duas tarefas iguais para o mesmo inquérito.
- A seleção de destinatários exclui inscrições suspensas e contas apagadas,
  suspensas ou ainda não confirmadas.
- Uma mensagem lida de outro tipo deixa de ser confundida com um lembrete
  pendente; a verificação considera também o produtor `pendingreminder`.
- Falhas de entrega são isoladas por destinatário, registadas no output do
  cron e deixam de impedir o processamento dos estudantes seguintes.
- Alterações de inscrição, estado da inscrição e atribuição/remoção de papel
  invalidam imediatamente a cache de pendências do utilizador afetado.
- Todos os eventos cujo `objectid` representa um inquérito declaram o
  remapeamento exigido pelo restauro de logs do Moodle e apresentam ligações
  de contexto quando o objeto ainda existe.
- Removida a propriedade obsoleta `blocking` das tarefas agendadas, sem
  desativar nenhuma tarefa.
- A verificação automática de lembretes passa a executar a cada minuto; o
  intervalo configurado por utilizador continua a decidir se há entrega, pelo
  que unidades em horas/minutos deixam de ficar limitadas pela antiga execução
  diária.
- Uma antecedência configurada como zero passa a significar corretamente
  “apenas quando bloquear”, e intervalos inferiores a um minuto são limitados
  à resolução mínima do cron para impedir envios em cada execução.
- Acrescentado o savepoint `2026092801` para registar as novas definições de
  eventos e atualizar as caches do Moodle, sem alterações ao esquema.
- Acrescentados testes de regressão para abertura agendada, produtores de
  mensagens, inscrições suspensas e mapeamento dos eventos.

## [2.23.1-beta34] - 2026-09-24 (versão 2026092417)

### Largura igual à Gestão de inquéritos

- A página **Gerir Mensagens e Notificações** passa a usar a mesma moldura larga do Moodle utilizada pelo dashboard de **Gestão de inquéritos**.
- Removida a limitação de coluna estreita, mantendo as margens e o comportamento responsivo do tema activo.
- Tabs, botão **Voltar**, barra de acções e campos preenchidos permanecem inalterados.

## [2.23.1-beta33] - 2026-09-24 (versão 2026092416)

### Área de comunicações mais ampla e campos preenchidos

- A página **Gerir Mensagens e Notificações** deixa de ficar presa a uma coluna estreita e passa a aproveitar a largura disponível do Moodle, com margens responsivas.
- Os campos passam a abrir preenchidos com o texto actualmente utilizado pelo plugin: a personalização guardada ou, quando não existe, o texto predefinido correspondente.
- Os marcadores dinâmicos (`{$a->survey}`, `{$a->course}`, `{$a->deadline}` e `{$a->count}`) permanecem visíveis e editáveis dentro dos campos.
- Continua possível limpar um campo e guardar para voltar ao texto predefinido.
- Guardar um campo sem alterar o texto predefinido mantém o fallback dinâmico, sem criar uma personalização redundante.
- Removida uma chamada duplicada aos botões de acção do formulário.

## [2.23.1-beta32] - 2026-09-24 (versão 2026092415)

### Tempo configurável do “Lembrar mais tarde”

- O adiamento do aviso tinha **4 horas** como valor predefinido; esta configuração passou para **Gerir Mensagens e Notificações → Aviso no ecrã**.
- O administrador pode escolher entre repetir o aviso periodicamente até o estudante responder ou apresentá-lo apenas uma vez.
- No modo periódico, o tempo de adiamento pode ser configurado em semanas, dias, horas, minutos ou segundos.
- O botão do estudante passa a indicar o intervalo real, por exemplo **Lembrar novamente em 4 horas**.
- No modo de apresentação única, o botão é apresentado como **Não voltar a mostrar**, tornando o comportamento explícito.
- Fechar o aviso através do X respeita a mesma regra e o mesmo intervalo configurado.
- Removida a configuração duplicada das definições gerais do módulo; o valor existente é preservado automaticamente.
- Acrescentada uma salvaguarda para manter o valor predefinido de quatro horas em instalações onde a configuração ainda não tenha sido gravada.

## [2.23.1-beta31] - 2026-09-24 (versão 2026092414)

### Gestão de mensagens organizada por separadores

- A página **Gerir Mensagens e Notificações** foi dividida em cinco separadores: novo inquérito, lembretes, disciplina bloqueada, aviso no ecrã e página bloqueada.
- Apenas o grupo em edição fica visível, eliminando a longa sequência de campos e tornando a configuração mais rápida e compreensível.
- O envio manual de lembretes passou para o separador **Lembretes**, junto das respectivas opções de texto e periodicidade.
- Removida desta página a navegação administrativa geral do Moodle, que não estava relacionada com as configurações do Ausculta.
- Acrescentado um botão **Voltar** que regressa à página exacta de origem, preservando o separador e os filtros do painel; em acessos directos, regressa ao Painel do Ausculta.
- O separador seleccionado é preservado depois de guardar alterações ou enviar lembretes.
- Incluídos navegação por teclado, adaptação móvel, modo escuro e uma barra inferior fixa para guardar ou cancelar.

## [2.23.1-beta30] - 2026-09-24 (versão 2026092413)

### Actualização imediata do painel

- Todas as acções de gestão actualizam os indicadores, gráficos, tabela e histórico por AJAX, sem recarregar a página inteira.
- A actualização cobre acções individuais e em massa, edição rápida, duplicação, reenvio de avisos, filtros, troca de separadores e o botão **Actualizar agora**.
- Corrigido o elemento de origem usado nas actualizações iniciadas dentro da tabela, que fazia algumas acções concluírem no servidor sem renovar os dados visíveis.
- Pesquisa, ordenação, vista em tabela/cartões, selecções e posição de deslocamento são preservadas durante a actualização.
- Removidos os redireccionamentos de contingência dos filtros e as recargas totais após acções; falhas de rede passam a ser comunicadas sem abandonar o painel.

## [2.23.1-beta29] - 2026-09-24 (versão 2026092412)

### Simplificação da seleção de categorias

- O campo passou a chamar-se apenas **Categorias de destino**.
- Removidos os prefixos “Categoria mãe”, “Categoria filha” e “Categoria neta” das opções.
- Mantido o caminho hierárquico completo de cada categoria para permitir uma identificação clara e sem redundância.

## [2.23.1-beta28] - 2026-09-24 (versão 2026092411)

### Duplicação por categorias hierárquicas

- Corrigida a interpretação de “grupos”: a duplicação em massa usa agora categorias de disciplinas, e não turmas/grupos internos do Moodle.
- O modal permite selecionar várias disciplinas e várias categorias mãe, filha ou neta.
- Selecionar uma categoria inclui automaticamente todas as disciplinas nela contidas e em todas as respetivas subcategorias.
- Disciplinas repetidas por sobreposição entre seleções diretas e categorias são consolidadas, criando apenas uma cópia por disciplina.
- Cada opção de categoria apresenta o nível e o caminho hierárquico completo para evitar ambiguidades.

## [2.23.1-beta27] - 2026-09-24 (versão 2026092410)

### Download Excel servido pela API de ficheiros do Moodle

- O livro Excel completo passa a ser construído num ficheiro temporário antes do envio ao navegador.
- A entrega usa `send_temp_file()`, que força o download e aplica os cabeçalhos HTTP, o tipo MIME e o tamanho corretos.
- Removida a inicialização de página HTML nos pedidos de Excel, CSV e PDF; ela permanece apenas na visualização para impressão.
- A correção abrange a exportação individual e a exportação conjunta, sem remover os gráficos nativos nem as folhas de dados.

## [2.23.1-beta26] - 2026-09-24 (versão 2026092409)

### Correção do download Excel

- Restaurados os cabeçalhos HTTP de ficheiro do `MoodleExcelWorkbook` na rotina personalizada que preserva gráficos nativos.
- A exportação Excel deixa de apresentar no navegador o conteúdo binário iniciado por `PK` e volta a descarregar um ficheiro `.xlsx`.
- A correção aplica-se tanto à exportação individual como à exportação conjunta de todos os inquéritos.
- Mantidos o dashboard, os oito gráficos editáveis, as folhas filtráveis e a folha técnica oculta.

## [2.23.1-beta25] - 2026-09-24 (versão 2026092408)

### Duplicação para várias disciplinas e turmas

- A ação **Duplicar** passou a aceitar várias disciplinas de destino na mesma operação.
- Foi acrescentada a seleção opcional de turmas/grupos, identificados por **Disciplina - Turma**, com pesquisa e seleção múltipla.
- Selecionar uma turma inclui automaticamente a respetiva disciplina; é criada apenas uma cópia por disciplina, limitada às turmas escolhidas.
- Quando uma disciplina e turmas dessa mesma disciplina são escolhidas, as turmas prevalecem como público-alvo, evitando uma cópia geral adicional.
- A operação é transacional: se um destino for inválido, nenhuma cópia parcial permanece criada.
- Definições e perguntas são copiadas; respostas continuam excluídas da duplicação.

## [2.23.1-beta24] - 2026-09-24 (versão 2026092407)

### Dashboard completo no Excel

- A primeira folha do Excel passou a ser um painel executivo com indicadores de inquéritos, disciplinas, convidados, concluídos, pendentes, participação e satisfação média.
- Foram incorporados gráficos nativos e editáveis para participação, evolução temporal, respostas e participação por disciplina, médias por pergunta, docentes selecionados, distribuição das escalas e preenchimento das perguntas.
- Os gráficos usam os docentes e modalidades efetivamente selecionados pelos estudantes na questão **Docente**.
- A folha técnica **Dados dos gráficos** fica oculta por predefinição, mas mantém as séries ligadas aos gráficos para auditoria e edição posterior no Excel.
- As folhas filtráveis de resumo, docentes, respostas e dados normalizados continuam incluídas no mesmo ficheiro.

## [2.23.1-beta23] - 2026-09-24 (versão 2026092406)

### Actualização automática das abas do painel

- Ao trocar entre **Visão geral**, **Gestão de inquéritos** e **Histórico de auditoria**, o painel agora solicita os dados mais recentes sem recarregar a página inteira.
- A actualização mantém os filtros, a aba seleccionada e a estrutura principal do Moodle.
- Foi acrescentado um estado visual de carregamento enquanto os dados são actualizados.
- Respostas antigas de pedidos AJAX deixam de substituir dados mais recentes quando o utilizador muda rapidamente de aba ou filtro.

## [2.23.1-beta22] - 2026-09-24 (versão 2026092405)

### Refinamento premium da página bloqueada

- A página de acesso condicionado recebeu uma composição institucional mais refinada, com fundo discreto, cartão proporcional, hierarquia visual mais forte e melhor aproveitamento do espaço.
- O cadeado passou para um emblema circular com halo, mantendo a leitura imediata do estado da disciplina.
- O rótulo de estado, o aviso, o contador de inquéritos e as acções foram reorganizados com cartões, contraste e espaçamento mais consistentes.
- Os textos continuam a ser dinâmicos e configuráveis no painel administrativo; não foram introduzidos textos fixos na interface.
- Mantidos o modo escuro, a adaptação para telemóveis, o foco por teclado e o respeito por `prefers-reduced-motion`.

## [2.23.1-beta21] - 2026-09-24 (versão 2026092404)

### Exportação de relatórios

- O Excel passou a ter uma estrutura curta e orientada para análise: resumo, resumo por docente, respostas em formato largo e dados normalizados para filtros e tabelas dinâmicas.
- Docentes e modalidades são obtidos exclusivamente das respostas à questão **Docente** escolhida pelo estudante; a informação administrativa do docente do inquérito deixou de ser usada como responsável da avaliação.
- A folha **Resumo por docente** contabiliza cada combinação docente/modalidade e mantém disciplina e inquérito como campos filtráveis.
- A folha **Dados para análise** apresenta uma linha por resposta e pergunta, com código da pergunta, secção, tipo, resposta visível e código numérico quando aplicável.
- O PDF foi simplificado para indicadores, docentes efectivamente seleccionados e uma tabela vertical de respostas, removendo gráficos e colunas técnicas difíceis de interpretar.
- O CSV acompanha os mesmos campos principais e identifica as perguntas como `P01`, `P02`, etc.; respostas anónimas usam apenas um número sequencial, sem expor o ID interno da resposta.

## [2.23.1-beta20] - 2026-09-24 (versão 2026092403)

### Aviso de acesso bloqueado

- O cadeado substituiu o chapéu académico na identificação visual da disciplina, eliminando a duplicação de símbolos principais.
- O estado de bloqueio passou para uma faixa compacta e estruturada, com título e orientação no mesmo bloco.
- A caixa foi reduzida em largura e altura, com menos espaços vazios e melhor hierarquia entre disciplina, aviso, pendência e acções.
- Mantidas a adaptação ao telemóvel, o modo escuro, a navegação por teclado e os textos dinâmicos configurados no painel administrativo.

## [2.23.1-beta19] - 2026-09-24 (versão 2026092402)

### Tipografia e cancelamento da resposta

- A página de resposta passou a herdar a fonte activa do tema Moodle, incluindo os controlos do formulário.
- Os tamanhos e pesos tipográficos foram preservados, mantendo perguntas, títulos e destaques em negrito.
- Para estudantes, o botão **Cancelar** regressa agora à página **As minhas disciplinas** do Moodle.
- No modo de pré-visualização, **Cancelar** continua a regressar à página normal do inquérito para preservar o fluxo de gestão.

## [2.23.1-beta18] - 2026-09-24 (versão 2026092401)

### Reenvio imediato do popup

- A acção administrativa **Reenviar aviso** reactiva o popup de todos os estudantes que ainda tenham o inquérito pendente.
- A reactivação ignora uma escolha anterior de **Lembrar mais tarde** e já não depende do sucesso da mensagem interna do Moodle.
- Estudantes sem inquéritos pendentes continuam excluídos pelo cálculo de elegibilidade no servidor.
- Em páginas activas, o intervalo de verificação foi reduzido para cinco segundos; estudantes offline recebem o popup quando voltarem a aceder ao Moodle.
- A auditoria regista separadamente as mensagens aceites e os popups reactivados.

## [2.23.1-beta17] - 2026-09-24 (versão 2026092400)

### Página de disciplina bloqueada

- O nome da disciplina deixou o cabeçalho lateral do Moodle e passou a integrar o centro do cartão, com tratamento próprio para nomes extensos.
- O cartão foi alargado e reorganizado numa estrutura institucional com identidade da disciplina, estado, aviso, pendências e acções claramente separadas.
- O indicador de inquéritos pendentes tornou-se clicável e conduz directamente à lista de respostas necessárias.
- A página recebeu melhor contraste, foco por teclado, modo escuro, movimentos discretos e adaptação completa para telemóveis.
- O rótulo de estado e os textos dos botões principal e secundário passaram a ser editáveis no painel de notificações.
- Os textos configuráveis aceitam as variáveis `{$a->course}` e `{$a->count}` para inserir dinamicamente a disciplina e a quantidade pendente.

## [2.23.1-beta16] - 2026-09-23 (versão 2026092306)

### Notificação interactiva de inquéritos pendentes

- O aviso automático foi redesenhado com um resumo visual, quantidade pendente e progresso concluído/total.
- Cada inquérito passou a ser um cartão clicável que abre directamente o respectivo formulário de resposta.
- Os cartões destacam disciplina, prazo, urgência e acção de resposta com hierarquia mais clara.
- O modal recebeu cabeçalho, botões, estados de foco, movimentos discretos e adaptação própria para telemóveis.
- Na página de resposta, o bloco genérico de requisitos de conclusão foi substituído pela descrição do inquérito; sem descrição, a área fica vazia.
- A repetição do nome do inquérito no cabeçalho nativo da actividade foi removida definitivamente.

## [2.23.1-beta15] - 2026-09-23 (versão 2026092305)

### Indicadores dos relatórios

- Os seis indicadores do resumo foram transformados em cartões KPI com ícones, cores semânticas e hierarquia visual mais clara.
- Indicadores ainda sem dados apresentam um travessão em vez de parecerem vazios ou incompletos.
- Os valores de maior e menor satisfação suportam textos extensos sem desorganizar a grelha.
- A grelha adapta-se a computador, tablet e telemóvel, preservando legibilidade e espaçamento.

## [2.23.1-beta14] - 2026-09-23 (versão 2026092304)

### Relatórios no Moodle

- A página de relatórios foi reorganizada nos separadores **Resumo**, **Perguntas** e **Respostas**.
- O separador Perguntas apresenta o texto, a secção, o tipo, a obrigatoriedade, a descrição e as opções de cada questão.
- O separador Respostas permite abrir cada submissão e consultar todas as perguntas e respostas directamente no Moodle, sem descarregar Excel.
- Inquéritos anónimos apresentam apenas uma numeração de submissão, nunca a identidade do estudante; inquéritos identificados mostram o respondente.
- Respostas vazias são indicadas explicitamente e valores de escolhas, escalas, múltipla escolha e docentes são apresentados com rótulos legíveis.
- As submissões são paginadas em grupos de dez e carregadas da mais recente para a mais antiga, evitando páginas pesadas.
- A área adapta-se a computadores e telemóveis, usando cartões expansíveis, navegação Bootstrap e estados vazios claros.

## [2.23.1-beta13] - 2026-09-23 (versão 2026092303)

### Interface de resposta

- Removida a repetição do nome do inquérito: a página utiliza apenas o título nativo da atividade apresentado pelo Moodle.
- O aviso de anonimato foi retirado do formulário e colocado num cartão centralizado imediatamente abaixo do título do inquérito.
- O aviso apresenta ícone de segurança, hierarquia visual clara e adaptação própria para telemóveis, usando componentes e variáveis Bootstrap.
- A informação adicional sobre rascunhos no servidor passou a acompanhar o aviso principal de anonimato no mesmo cartão.

## [2.23.1-beta12] - 2026-09-23 (versão 2026092302)

### Melhorado

- A pergunta **Docente da disciplina** mostra ao estudante apenas docentes que partilham pelo menos uma turma, usando os grupos internos da disciplina.
- Estudantes e docentes com várias turmas são suportados; a lista reúne os docentes de todas as turmas partilhadas e remove duplicados.
- A validação no servidor rejeita docentes inscritos apenas noutras turmas, mesmo que o identificador seja enviado manualmente.
- O construtor e a pré-visualização de gestão continuam a apresentar todos os docentes elegíveis da disciplina.

## [2.23.1-beta11] - 2026-09-23 (versão 2026092301)

### Base consolidada

- Construída diretamente sobre a versão funcional `2.23.0-beta30` (`2026091613`).
- Preservadas a matriz Likert avançada, a edição de matrizes, os relatórios, as exportações e todas as melhorias acumuladas até à beta30.

### Adicionado

- Nova pergunta **Docente da disciplina**, alimentada apenas pelos docentes com inscrição ativa na própria disciplina.
- Seleção progressiva de até três docentes, indicando para cada um **Teoria**, **Práticas** ou **Teoria e Práticas**.
- Relatórios e exportações apresentam o nome do docente e a modalidade selecionada.

### Melhorado

- O seletor começa com um único docente; a modalidade e os docentes adicionais aparecem apenas quando necessários.
- A barra de progresso permanece visível ao percorrer inquéritos longos e respeita a navegação fixa do tema Moodle.
- Os requisitos de conclusão aparecem apenas durante a resposta real do estudante, não no construtor, relatórios ou pré-visualização.
- O formulário dinâmico utiliza um único par de botões Guardar/Cancelar e apresenta uma mensagem localizável em vez de `undefined` quando ocorre uma falha.
- Compatibilidade declarada até Moodle 5.2.

# 2.23.0-beta21 - 2026-09-16

- Removido o travessão longo dos textos, seletores, valores vazios, cabeçalhos de exportação e títulos apresentados aos utilizadores.
- Os valores opcionais em falta ficam vazios e as frases usam pontuação natural.
- Versão interna `2026091604`.

# 2.23.0-beta20 - 2026-09-16

- A exportação Excel combinada inclui Guia, Resumo geral, Dados para análise e Dicionário de perguntas, mantendo também uma folha detalhada por inquérito.
- Dados para análise usa uma linha por resposta e pergunta, com disciplina, docente, matriz/secção, resposta apresentada e código numérico para facilitar filtros, tabelas dinâmicas e gráficos.
- Resumo geral apresenta contagens e indicadores numéricos comparáveis entre disciplinas; o Guia explica o conteúdo e sugere como criar gráficos.
- O atalho CSV da gestão de inquéritos foi substituído por Excel (.xlsx).
- Versão interna `2026091603`.

# 2.23.0-beta19 - 2026-09-16

- O construtor permite exportar perguntas em JSON ou CSV e importar automaticamente ambos os formatos.
- O CSV usa uma linha por pergunta e preserva secções, obrigatoriedade, descrição, ajuda, opções e a identidade das matrizes Likert.
- O ficheiro CSV é UTF-8, compatível com Excel em configurações portuguesas e protege textos que poderiam ser interpretados como fórmulas.
- Versão interna `2026091602`.

# 2.23.0-beta18 - 2026-09-16

- A página de inquéritos pendentes usa toda a largura disponível em computador, preservando os textos e botões completos.
- Em telemóveis, cada inquérito é apresentado como um cartão com rótulos, sem cortar nomes, datas, estados ou a ação de resposta.
- Versão interna `2026091601`.

# 2.23.0-beta17 - 2026-09-16

- Exportação Excel dos inquéritos selecionados e de todos os inquéritos num único ficheiro, com uma folha por inquérito identificada pela disciplina.
- Cada folha inclui identificação, perguntas, opções e respostas, incluindo perguntas de inquéritos ainda sem respostas.
- Versão interna `2026091600`.

# 2.23.0-beta16 - 2026-09-15

- Removida do construtor a faixa de informação da atividade com «Submeter o inquérito de satisfação», usando a API do Moodle para desativar esse cabeçalho nesta página.
- Versão interna `2026091507`.

# 2.23.0-beta15 - 2026-09-15

- No construtor em computador, as perguntas têm deslocamento independente, mantendo o título e os tipos de pergunta visíveis.
- Área de perguntas acessível pelo teclado; menu com deslocamento próprio quando a altura disponível não permite mostrar todos os tipos.
- Em ecrãs pequenos mantém-se a disposição vertical para preservar o espaço de leitura.
- Versão interna `2026091506`.

# 2.23.0-beta14 - 2026-09-15

- Área de resposta e pré-visualização centrada e limitada a 68rem, com cabeçalho, avisos e perguntas alinhados.
- Largura adaptável ao ecrã em telemóveis e deslocamento horizontal da matriz quando necessário.
- Versão interna `2026091505`.

# 2.23.0-beta13 - 2026-09-15

- Corrigido o erro `MoodleExcelWorksheet::set_selection()` na exportação Excel, usando apenas a API pública suportada pelo Moodle.
- Novo botão «Exportar todos para Excel» no painel, independente da seleção e dos filtros da lista.
- Livro com índice de inquéritos e folhas de Perguntas, Respostas e Resumo para cada inquérito, incluindo os que ainda não têm respostas.
- Perguntas incluem afirmações da matriz, opções da escala, obrigatoriedade, descrição e ajuda. Respostas identificam cada pergunta pelo seu ID.
- Preservados zeros iniciais de respostas textuais e o anonimato. Exportação em lote verifica a permissão de exportar em cada atividade e não omite silenciosamente falhas.
- Versão interna `2026091504`.

# 2.23.0-beta12 - 2026-09-15

- Mensagens após submissão com ícone, título, espaçamento e cores suaves, incluindo no Painel do utilizador.
- Estilo coerente para confirmação final, inquéritos ainda pendentes e teste de pré-visualização.
- Mantidos o botão de fechar e os avisos acessíveis das notificações nativas do Moodle; estilo limitado às mensagens do plugin.
- Versão interna `2026091503`.

# 2.23.0-beta11 - 2026-09-15

- Painel, editor, pré-visualização e formulário aproveitam a largura disponível, mantendo as margens e o espaço dos painéis laterais do Moodle.
- Paleta de perguntas com largura limitada, deixando o restante espaço para o editor.
- A grelha Likert ocupa toda a largura do cartão, abaixo do título e das ações; deslocamento horizontal disponível em ecrãs pequenos.
- Cabeçalho do inquérito conta cada matriz como uma pergunta, em coerência com o editor e o progresso.
- Mensagens de bloqueio, notificação e criação usam «inquérito» em vez do nome do plugin para referir o questionário.
- Versão interna `2026091502`.

# 2.23.0-beta10 - 2026-09-15

## Matriz única no editor

- Cada matriz aparece como um único item e conta como uma pergunta no editor, com as afirmações e a escala apresentadas numa grelha.
- O indicador de progresso do formulário conta cada matriz como um item; os rascunhos continuam a guardar cada resposta.
- Editar abre todas as afirmações no mesmo modal; duplicar, eliminar e arrastar atuam sobre a matriz inteira.
- Identificação persistente de matrizes novas e existentes; matrizes distintas não se juntam ao serem reordenadas.
- Migração preserva IDs e respostas existentes. Matrizes com respostas protegem as afirmações e valores da escala contra alterações estruturais.
- Mantidas as correções da grelha de resposta e dos botões do modal da beta9.
- Versão interna `2026091501`.

# 2.23.0-beta9 - 2026-09-14

## Matriz Likert

- Uma única grelha com cabeçalho comum, afirmações nas linhas e opções alinhadas nas colunas.
- Controlos de resposta visíveis: apenas o texto repetido das opções fica oculto visualmente, mantendo as etiquetas acessíveis.
- Deslocamento horizontal dentro da matriz em telemóveis, mantendo a escala e os controlos alinhados.
- Mantidos os grupos nativos Moodle, nomes dos campos, validação e suporte a rascunhos.
- Removidos os botões internos duplicados do formulário da matriz; o modal mantém os botões do rodapé.
- Versão interna `2026091500`, superior a `2026091499`, com ponto de atualização Moodle.

# 2.23.0-beta8 - 2026-09-14

## Atualização Moodle

- Aumentado explicitamente o número interno do plugin para `2026091499`.
- Adicionado um novo ponto de atualização para o Moodle reconhecer e aplicar as correções do painel e da Matriz Likert.

# 2.23.0-beta7 - 2026-09-14

## Painel administrativo e Matriz Likert

- Removida a estrutura visual de aplicação independente do painel administrativo.
- O painel passa a usar o título, a largura, o fundo e a navegação visual do tema Moodle.
- A barra lateral própria foi substituída por separadores horizontais nativos.
- Mantidos filtros AJAX, gráficos, gestão em massa, auditoria e notificações.
- Corrigida a falha que impedia o formulário da Matriz Likert de abrir.
- Erros ao carregar formulários deixam de produzir a mensagem vazia “undefined”.

# 2.23.0-beta6 - 2026-09-14

## Relatórios

- Cabeçalho e indicadores reorganizados para leitura rápida.
- Removidos nomes técnicos dos tipos de gráfico da interface.
- Relatórios sem respostas mostram agora um estado vazio claro.
- O gráfico de participação não é criado quando não há dados, evitando um gráfico zero/zero enganador.

# 2.23.0-beta3 - 2026-09-14

## Criação e segurança do bloqueio

- Removidos “Unidade Curricular” e “Categoria/Subcategoria” da criação individual; os valores passam a ser obtidos automaticamente da disciplina Moodle.
- A criação individual e em massa cria sempre inquéritos com bloqueio limitado à própria disciplina.
- O âmbito “Todas as disciplinas” só pode ser ativado por administradores na edição rápida do painel central, numa secção própria com aviso de impacto.
- Inquéritos com bloqueio global ficam identificados no painel por um distintivo vermelho “Bloqueio global”, tanto na tabela como nos cartões.
- Removida a antiga predefinição global de âmbito, evitando que novos inquéritos herdem silenciosamente um bloqueio a todas as disciplinas.

# 2.23.0-beta4 - 2026-09-14

## Escala Likert

- “Escala Likert” passou a ser criada como uma matriz real: várias afirmações nas linhas e uma escala comum nas colunas.
- O construtor apresenta um formulário específico para título, afirmações e níveis ordenados de concordância.
- O padrão voltou à escala original de concordância de cinco pontos: “Discordo totalmente” a “Concordo totalmente”.
- Perguntas antigas continuam compatíveis e os itens Likert isolados passaram a manter a escala na horizontal, com deslocamento horizontal em ecrãs pequenos.
- A matriz continua a guardar cada afirmação como pergunta independente, preservando respostas, relatórios, exportações, backups e integrações existentes.

# 2.23.0-beta5 - 2026-09-14

## Visualização simplificada

- A página do inquérito deixou de mostrar metadados, datas, distintivos e descrição no cabeçalho de resposta.
- O estudante vê uma apresentação limpa com o nome do inquérito e as questões.
- No modo de gestão, os atalhos do construtor, relatórios e pré-visualização continuam disponíveis.

## [1.1.1] - 2026-07-22 (versão 2026072214)

### Corrigido

- Reduzido o TTL da cache `pendingblock` de 300 para 20 segundos. Esta
  cache guarda, por utilizador, se uma disciplina está bloqueada; a
  tarefa agendada já a purgava imediatamente sempre que uma transição de
  estado real acontecia, mas isso só funciona se o cron do site correr
  mesmo a cada minuto. Em servidores onde o cron corre com menos
  frequência, o TTL de 300s era o verdadeiro limite máximo de atraso
  entre a hora de bloqueio configurada e o bloqueio efetivo ser
  aplicado. Com 20s, esse atraso fica limitado a bem menos de um minuto,
  independentemente da fiabilidade do cron do servidor.

## [1.1.0] - 2026-07-22 (versão 2026072213)

### Adicionado

- **Painel central de gestão de inquéritos**, restrito a administradores
  e utilizadores com a nova capability
  `mod/satisfactionsurvey:managesurveys` (contexto de sistema, papel de
  gestor por defeito):
  - **Criação em massa**: aplicar o mesmo modelo de inquérito (nome,
    datas, obrigatoriedade, anonimato e, opcionalmente, um conjunto de
    perguntas em JSON) a várias disciplinas de uma só vez
    (`bulk_create.php`).
  - **Forçar bloqueio/desbloqueio agora**, por inquérito, diretamente a
    partir do dashboard, sem esperar pelas datas configuradas - mantendo
    a mesma fonte única de verdade (ajusta apenas as datas, nunca
    introduz uma flag de estado paralela).
  - **Eliminar** inquéritos diretamente do painel, com confirmação e
    submissão por POST.
  - **Ajuste de datas em massa**: selecionar vários inquéritos e
    adiantar/atrasar as suas datas de bloqueio/encerramento em blocos de
    1 ou 7 dias.
- Corrigido o contexto declarado de `mod/satisfactionsurvey:viewdashboard`
  (era `CONTEXT_COURSECAT`, passou a `CONTEXT_SYSTEM`) para coincidir
  com o uso real no `dashboard.php`.

## [1.0.7] - 2026-07-22 (versão 2026072206)

### Corrigido (crítico)

- **O sistema de bloqueio de disciplinas nunca funcionava.** A função
  `after_require_login` estava nomeada como `satisfactionsurvey_after_require_login`,
  mas o core do Moodle descobre este tipo de callback genérico (via
  `get_plugins_with_function()`) usando o nome completo do componente:
  `mod_satisfactionsurvey_after_require_login`. Por não corresponder, o
  Moodle nunca chamava a função, e o bloqueio nunca era acionado -
  independentemente de datas, configurações ou qualquer outra lógica
  estar correta.
- O mesmo problema afetava `get_fontawesome_icon_map`, agora também
  corrigido para `mod_satisfactionsurvey_get_fontawesome_icon_map`.
- Corrigida uma comparação estrita remanescente em
  `update_survey_states` (`$survey->mandatory === 1`) que impedia a
  fila de notificação de bloqueio de funcionar corretamente.

### Adicionado

- `cli/diagnose_blocking.php`: ferramenta de diagnóstico que confirma se
  o core do Moodle deteta corretamente os callbacks do plugin, mostra o
  estado calculado de cada inquérito, e simula `is_course_blocked()`
  para um par utilizador/curso, sem depender do browser ou da cache.

## [1.0.2] - 2026-07-22 (versão 2026072201)

### Alterado

- Dashboard: filtros reorganizados com hierarquia de três níveis:
  **Período de execução** (categoria mãe) → **Categoria** (filhas) →
  **Disciplina** (cursos).
- Dropdowns de curso, docente e ano agora populados a partir do
  catálogo completo do site (não apenas de inquéritos existentes),
  evitando selects vazios com apenas "All".
- Dropdown de docentes populado a partir de atribuições de papel
  (editingteacher/teacher/manager) em vez de apenas docentes já
  configurados como responsáveis de inquérito.

## [1.0.1] - 2026-07-22 (versão 2026072200)

### Alterado

- Bump de versão de manutenção para permitir a atualização do plugin em
  instalações existentes (sem alterações de esquema ou de dados).

## [internal-1.0.0] - 2026-07-10 (versão 2026071000)

### Adicionado

- Módulo de atividade **Inquérito de Satisfação**, totalmente integrado
  na interface nativa "Adicionar atividade" do Moodle.
- Construtor dinâmico de perguntas com 12 tipos: escala 1-5, escala 1-10,
  Likert, Sim/Não, escolha única, escolha múltipla, dropdown, estrelas,
  texto curto, texto longo, comentários, avaliação numérica.
- Drag-and-drop de reordenação de perguntas (nativo HTML5 + fallback de
  teclado acessível).
- Duplicação, importação e exportação JSON de perguntas.
- Popup automático de inquéritos pendentes no login, com "Responder Agora"
  e "Lembrar Mais Tarde".
- Bloqueio automático de disciplinas para inquéritos obrigatórios em
  estado de bloqueio, com desbloqueio imediato após resposta (sem logout).
- Página dedicada de inquéritos pendentes com barra de progresso.
- Dashboard administrativo com 8 KPIs e filtros persistentes.
- Relatórios por inquérito: 6 indicadores, ranking de perguntas, 6 tipos
  de gráfico Chart.js (barras, pizza, linhas, radar, área, rosca).
- Comparações entre cursos, docentes e anos no dashboard.
- Exportações Excel, CSV, PDF (com gráficos capturados) e Impressão.
- Sistema de anonimato robusto: respostas anónimas nunca ligadas à
  identidade do utilizador; participação registada separadamente para
  suportar pendências/bloqueio sem comprometer o anonimato.
- Privacy API (GDPR) completa: exportação e eliminação de dados pessoais
  respeitando a garantia de anonimato.
- Backup & Restore completos, incluindo dados de utilizador opcionais.
- Web Services para o popup, construtor de perguntas, relatórios e
  submissão externa de respostas.
- Suite de testes: 22 classes PHPUnit e 7 cenários Behat.
- Suporte total a MySQL/MariaDB e PostgreSQL.
- Interface Bootstrap 5 com modo escuro e layout responsivo.

### Segurança

- Rate limiting configurável em submissões, pedidos de relatório e
  exportações.
- Auditoria de aplicação complementar ao logstore standard, com
  pseudonimização (não eliminação) em pedidos de privacidade, preservando
  a integridade da trilha de segurança.
- Todas as consultas SQL usam prepared statements; toda a saída HTML é
  escapada via `format_string`/`format_text`/Mustache.

## Convenção de versionamento futuro

Cada nova versão adiciona uma secção `## [X.Y.Z] - AAAA-MM-DD (versão
YYYYMMDDXX)` acima desta linha, com as subsecções `Adicionado`,
`Alterado`, `Corrigido`, `Removido` e `Segurança` conforme aplicável.
Toda a alteração de esquema de base de dados deve ser acompanhada de um
passo correspondente em `db/upgrade.php`, seguindo o padrão de savepoint
documentado nesse ficheiro.
# 2.22.0 - 2026-09-11

## Correcções de lançamento

- Corrigido o tipo inicial do construtor: novas perguntas começam em **Escala Likert**, que está disponível na paleta.
- Mantidas as escalas 1-5 e 1-10 para edição e resposta de actividades antigas, embora não sejam sugeridas para novas perguntas.
- Adicionados rótulos configuráveis para os extremos das escalas 1-5 e 1-10.
- Corrigida a exportação/importação JSON para preservar a secção de cada pergunta.
- Corrigida a validação no navegador para perguntas de escolha múltipla.
- Rejeitados valores vazios ou repetidos nas opções de perguntas fechadas.
- Removido o diagnóstico técnico da grelha Likert do formulário normal de resposta, evitando ruído para gestores e respondentes.
# 2.22.1 - 2026-09-11

## Visualização

- Melhorada a adaptação ao telemóvel e a navegação por teclado para estudantes e gestores.
- Os rótulos das opções Likert passam a permanecer visíveis em grelhas móveis.
- Secções do formulário e paleta do construtor recebem orientação visual persistente.
- Melhorado o foco, espaçamento, quebra de texto e tamanho dos botões em ecrãs pequenos.
# 2.22.2 - 2026-09-11

## Experiência de gestão

- Identificado claramente o contexto de gestão na página do inquérito.
- Barra de acções do criador/admin permanece acessível durante a leitura da página.
# 2.23.0-beta1 - 2026-09-12

## Fundação dos rascunhos

- Adicionados três modos por inquérito: sem rascunho, apenas no navegador e no servidor.
- Criada uma área de armazenamento temporário separada das respostas finais e dos relatórios.
- Adicionada cobertura de privacidade, eliminação e backup da configuração.
- O modo servidor explicita a associação temporária em inquéritos anónimos.
- Adicionada barra de progresso, gravação automática, recuperação e eliminação manual do rascunho.
- O rascunho do servidor é eliminado atomicamente após a resposta final e limpo quando o inquérito fecha ou após 30 dias.
- Removidas chaves de tradução duplicadas que faziam o último texto declarado substituir silenciosamente o primeiro.
- Reposto o gerador de dados de teste Moodle em falta e incluído o âmbito de bloqueio nos backups.

# 2.23.0-beta2 - 2026-09-12

## Lembretes imediatos

- O envio manual reativa o aviso visual mesmo quando o estudante tinha escolhido “Lembrar mais tarde”.
- Estudantes com inquéritos pendentes recebem o aviso numa página já aberta em até 15 segundos, sem atualizar ou navegar.
- O botão global “Enviar lembretes agora” ignora o intervalo automático e mostra a quantidade realmente enviada.
- Corrigido o envio em massa, cujo modal abria com assunto e mensagem vazios e não permitia concluir o envio.
- Os lembretes manuais usam agora os textos configurados pelo administrador e substituem corretamente inquérito, disciplina e data limite.
# 2.23.0-beta22 - 2026-09-16
- A lista de inquéritos pendentes oculta Unidade Curricular e Docente responsável quando não existem dados.
- A tabela usa a largura disponível e mantém o botão Responder visível sem deslocamento horizontal desnecessário.
- Corrigida a concordância da contagem: 1 Inquérito Pendente e vários Inquéritos Pendentes.
- Versão interna 2026091605.
# 2.23.0-beta23 - 2026-09-16
- A lista de pendentes mostra apenas disciplina, nome do inquérito, datas de abertura, encerramento e bloqueio quando definidas, e o botão Responder.
- Removidas colunas secundárias que obrigavam a deslocamento horizontal.
- Versão interna 2026091606.
# 2.23.0-beta24 - 2026-09-16
- Removidos os botões Guardar alterações e Cancelar duplicados do formulário de perguntas no modal.
- O modal mantém uma única barra de ações inferior.
- Versão interna 2026091607.
# 2.23.0-beta25 - 2026-09-16
- Aumentado o bloco de inquéritos pendentes e redistribuídas as colunas para manter o botão Responder totalmente visível.
- Removido código de urgência que já não era usado pela nova apresentação das datas.
- Versão interna 2026091608.
# 2.23.0-beta26 - 2026-09-16
- Melhorado o layout do bloco de inquéritos pendentes, com mais espaço interno, hierarquia visual e tabela enquadrada.
- Ajustado o espaçamento das linhas para facilitar a leitura em desktop e telemóvel.
- Versão interna 2026091609.
# 2.23.0-beta27 - 2026-09-16
- Adicionado botão de retorno contextual na página de inquéritos pendentes.
- Ao concluir o último inquérito, o utilizador regressa à disciplina de origem.
- Versão interna 2026091610.
# 2.23.0-beta28 - 2026-09-16
- Preservado o destino contextual ao avançar entre vários inquéritos pendentes.
- O botão de retorno e o redirecionamento após a última resposta mantêm a origem escolhida.
- Versão interna 2026091611.
# 2.23.0-beta29 - 2026-09-16
- Melhorado o layout da confirmação de resposta submetida.
- O acesso aos inquéritos pendentes passou a ser apresentado como botão de ação destacado.
- Versão interna 2026091612.
# 2.23.0-beta30 - 2026-09-16
- Removido o botão global “Exportar todos para Excel” do cabeçalho do painel.
- As exportações continuam disponíveis na área de gestão de inquéritos.
- Versão interna 2026091613.

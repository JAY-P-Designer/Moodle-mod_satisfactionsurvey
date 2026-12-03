# Checklist de Validação Pré-Produção

## 1. Instalação e schema

- [ ] `php admin/cli/upgrade.php` corre sem erros em ambiente limpo.
- [ ] XMLDB Editor → "Check indexes" e "Check foreign keys" sem avisos.
- [ ] Atualização a partir de `2026092417` executa o savepoint
      `2026092800`, preserva configurações e aceita `course.fullname` com
      mais de 255 caracteres.
- [ ] Testado em MySQL/MariaDB **e** PostgreSQL.
- [ ] "Inquérito de Satisfação" aparece em "Adicionar atividade".
- [ ] Desinstalação limpa tabelas, capabilities, preferências e as três
      caches, sem remover preferências de componentes com prefixos semelhantes.

## 2. Funcionalidades essenciais

- [ ] Criar inquérito com todos os campos da especificação.
- [ ] Construtor de perguntas: adicionar os 12 tipos, reordenar
      (arrastar e teclado), duplicar, eliminar, importar/exportar JSON e CSV,
      e importar XML exportado da atividade Feedback do Moodle.
- [ ] Estudante responde e a resposta é guardada corretamente.
- [ ] Inquérito de resposta única rejeita segunda submissão.
- [ ] Popup automático aparece no login com inquérito pendente e
      desaparece com "Responder mais tarde" pelo intervalo configurado.
- [ ] Um inquérito com abertura futura envia o aviso de novo inquérito na
      primeira execução do cron após a data de abertura, sem duplicação.
- [ ] Inscrições suspensas e contas suspensas/apagadas não recebem avisos;
      reativar a inscrição atualiza as pendências sem purga manual de cache.
- [ ] Bloqueio de disciplina ativa na data de bloqueio e desbloqueia
      **imediatamente após resposta, sem logout**.
- [ ] Docentes/gestores nunca são bloqueados (capability `exempt`).
- [ ] Página de pendentes mostra progresso correto ("X de Y · Z%").

## 3. Anonimato (crítico)

- [ ] Resposta a inquérito anónimo grava `userid = 0` e `anonhash`
      aleatório - nunca o `userid` real.
- [ ] Participação (`_completed`) regista sempre o `userid` real, mesmo
      em inquéritos anónimos.
- [ ] O evento `response_submitted` nunca usa o id da resposta como
      objectid (usa o id do inquérito) - confirmar no logstore que
      nenhuma entrada liga um utilizador a conteúdo de resposta anónima.
- [ ] Exportações (Excel/CSV/PDF) de inquérito anónimo mostram
      "Anónimo" como respondente.
- [ ] Restore de uma resposta anónima gera **sempre** um `anonhash`
      novo, nunca reutiliza o do backup.

## 4. Dashboard e Relatórios

- [ ] Os 8 KPIs do dashboard mostram valores corretos e coerentes.
- [ ] Filtros persistem entre sessões e podem ser repostos.
- [ ] Os 6 indicadores e o ranking de perguntas refletem os dados reais.
- [ ] Os 6 tipos de gráfico renderizam corretamente em modo claro e
      escuro.
- [ ] Comparações (curso/docente/ano) só aparecem com ≥ 2 grupos.

## 5. Exportações

- [ ] Excel: coluna por pergunta, cabeçalho congelado, autofiltro.
- [ ] CSV: acentuação correta (UTF-8 BOM) ao abrir em Excel.
- [ ] PDF: logótipo, cabeçalho institucional, gráficos capturados (ou
      fallback tabular), ranking, tabela completa, numeração de páginas.
- [ ] Impressão: layout limpo, sem botões nem elementos de navegação.

## 6. Segurança

- [ ] Todas as ações mutáveis (submeter, eliminar, reordenar, exportar)
      exigem sesskey.
- [ ] Capabilities corretas em cada página e web service.
- [ ] Rate limiting bloqueia submissões/exportações em excesso.
- [ ] Nenhuma query SQL concatenada com input do utilizador (auditado
      nas Partes 3/4 - 100% prepared statements).
- [ ] Snapshots de gráficos (upload PNG) validam magic bytes e tamanho
      máximo antes de gravar.

## 7. Privacidade (RGPD)

- [ ] `get_contexts_for_userid()` devolve o contexto correto mesmo para
      utilizadores que só responderam a inquéritos anónimos.
- [ ] Exportação de dados nunca inclui conteúdo de resposta anónima sob
      o utilizador requerente.
- [ ] Eliminação de dados remove participação e respostas identificadas,
      mas preserva a definição do inquérito e as perguntas.
- [ ] Seleções de docentes são exportadas sem revelar o respondente e
      removidas seletivamente de respostas e rascunhos.
- [ ] Capturas temporárias dos gráficos são exportáveis, elimináveis e
      purgadas depois da geração do PDF ou após interrupção do pedido.
- [ ] Registos de auditoria são pseudonimizados (não eliminados) num
      pedido de eliminação, incluindo `userid`, IP e referências ao sujeito.

## 8. Backup & Restore

- [ ] Backup + restore de um curso completo preserva perguntas, opções
      e (quando solicitado) respostas.
- [ ] Restauro para outro curso remapeia corretamente grupos e
      utilizadores.
- [ ] Respostas do tipo Docente e rascunhos remapeiam ids internos de
      perguntas/utilizadores sem criar referências órfãs.
- [ ] Duplicação para outra disciplina usa o docente elegível pela capacidade
      `mod/satisfactionsurvey:bereviewed` e os metadados do destino, incluindo
      funções personalizadas, copia ficheiros incorporados da descrição e não
      copia respostas.
- [ ] Datas ajustadas corretamente com `apply_date_offset`.

## 9. Testes automatizados

- [ ] Suite PHPUnit completa corre sem falhas no ambiente de CI.
- [ ] Cenários Behat correm sem falhas (incluindo os marcados
      `@javascript`).
- [ ] Cobertura de código revista para as camadas críticas (submission,
      pending/blocking, privacy).
- [ ] Tarefas agendadas verificadas em **Administração do site → Servidor →
      Tarefas → Tarefas agendadas** e cron configurado para executar a cada minuto.

## 10. Acessibilidade e UX

- [ ] Drag-and-drop do construtor tem alternativa de teclado funcional.
- [ ] Contraste e foco visível em modo claro e escuro.
- [ ] Barra de progresso e badges de estado têm `aria-*` adequados.
- [ ] Formulário de resposta funciona sem JavaScript (estrelas
      degradam para rádio simples).

## 11. Documentação

- [ ] `readme.md`, `CHANGELOG.md` e os manuais em `docs/` refletem a
      versão instalada.
- [ ] Manuais de administrador, docente e estudante revistos por um
      utilizador real de cada perfil antes do lançamento.

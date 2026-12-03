# Manual do Docente

## 1. Criar um Inquérito de Satisfação

1. No seu curso, **Ativar edição → Adicionar uma atividade ou recurso →
   Inquérito de Satisfação**.
2. Preencha os campos principais:

| Campo | Descrição |
|---|---|
| Nome | Título visível na disciplina |
| Descrição | Contexto apresentado ao estudante |
| Unidade Curricular | Texto livre, usado nos filtros do dashboard |
| Categoria | Categoria do curso alvo (opcional) |
| Docente responsável | Selecionado entre utilizadores com permissão de gestão no curso |

3. Configure as **datas**:
   - **Data de abertura** - a partir de quando aceita respostas.
   - **Data de bloqueio** - a partir de quando, se o inquérito for
     obrigatório, a disciplina relacionada fica bloqueada para quem não
     respondeu.
   - **Data de encerramento** - deixa de aceitar respostas.
   - Regra: abertura ≤ bloqueio ≤ encerramento (validado no formulário).

4. Configure as **opções de resposta**:
   - **Resposta obrigatória** - participa no bloqueio de disciplinas.
   - **Resposta única** - cada utilizador só pode responder uma vez.
   - **Respostas anónimas** - quando ativado, a identidade nunca é ligada
     ao conteúdo da resposta (ver §5).

5. Configure o **público-alvo**: todos os inscritos, ou grupos
   específicos.

## 2. Construtor de Perguntas

Após guardar a atividade, aceda a **Construtor de perguntas** (link na
página do inquérito ou na navegação da atividade).

### 2.1 Adicionar uma pergunta

Clique num tipo na paleta à esquerda:

| Tipo | Uso recomendado |
|---|---|
| Escala 1-5 / 1-10 | Avaliações rápidas de satisfação |
| Likert | Concordância com afirmações |
| Sim/Não | Perguntas binárias |
| Escolha única | Selecionar uma entre várias opções |
| Escolha múltipla | Selecionar várias opções (com mínimo/máximo configurável) |
| Dropdown | Como escolha única, em formato compacto |
| Estrelas | Avaliação visual (estrelas configuráveis, 2 a 10) |
| Docente da disciplina | Docentes elegíveis dos grupos partilhados ou docentes sem grupo para estudantes sem grupo; um único docente é seleccionado automaticamente |
| Texto curto | Respostas de uma linha |
| Texto longo / Comentários | Feedback aberto |
| Avaliação numérica | Valores dentro de um intervalo configurável |

Preencha nome, descrição, texto de ajuda, placeholder e se é obrigatória.
Para tipos com opções, escreva uma opção por linha (formato
`valor|texto`, ou apenas texto para numeração automática).

### 2.2 Reordenar, duplicar e eliminar

- **Arrastar** o ícone à esquerda de cada pergunta para reordenar (ou
  utilize as setas ↑/↓ com o teclado, para acessibilidade).
- **Duplicar** cria uma cópia idêntica no fim da lista - útil para
  variantes de uma pergunta.
- **Eliminar** pede confirmação; remove também as respostas já dadas a
  essa pergunta (não afeta as restantes).

### 2.3 Importar e exportar perguntas

- **Exportar perguntas** descarrega um ficheiro JSON com toda a
  estrutura do inquérito atual.
- **Importar perguntas** (noutro inquérito) carrega ficheiros JSON, CSV ou
  XML exportado da atividade Feedback do Moodle, acrescentando as perguntas
  ao inquérito de destino - forma rápida de
  reutilizar um modelo entre disciplinas ou semestres.

## 3. Acompanhar respostas e relatórios

Aceda a **Relatórios** na página do inquérito.

### 3.1 Indicadores

Participação, número de respostas, média global, desvio padrão, pergunta
com maior e menor satisfação.

### 3.2 Ranking das perguntas

Tabela ordenada por média decrescente, útil para identificar rapidamente
os pontos fortes e fracos do período avaliado.

### 3.3 Gráficos

Participação (rosca), médias por pergunta (barras), perfil das
perguntas (radar, quando há 3 ou mais perguntas numéricas), distribuição
de respostas (barras), escolhas (pizza) e respostas ao longo do tempo
(área).

## 4. Exportar dados

Na página de Relatórios, escolha o formato:

| Formato | Conteúdo |
|---|---|
| Excel | Folha "Respostas" (uma coluna por pergunta) + folha "Resumo" |
| CSV | Tabela de respostas simples |
| PDF | Cabeçalho institucional, indicadores, gráficos, ranking, tabela completa |
| Impressão | Layout otimizado para impressão direta do browser |

> Antes de exportar em PDF, aguarde que os gráficos da página de
> Relatórios terminem de carregar - o PDF inclui uma captura exata dos
> gráficos visíveis. Se os gráficos não carregarem a tempo, o PDF é
> gerado na mesma, com uma nota a remeter para a página de Relatórios.

## 5. Sobre o anonimato

Quando **Respostas anónimas** está ativado:

- A identidade de quem responde **nunca** é guardada junto do conteúdo
  da resposta.
- Ainda assim, o sistema sabe **quem já respondeu** (sem saber **o que**
  respondeu) - é essa a informação que permite ao popup automático e ao
  bloqueio de disciplinas funcionarem sem comprometer o anonimato.
- Consequência prática: mesmo como docente responsável, não é possível
  ligar uma resposta anónima a um estudante específico, em lado nenhum
  da interface, dos relatórios ou das exportações.

## 6. Boas práticas

- Prefira **Likert** ou **Escala 1-5** para perguntas centrais de
  satisfação - os relatórios agregam-nas automaticamente em estatísticas
  e nos gráficos radar/ranking.
- Use **duplicar** para criar variantes de uma pergunta entre unidades
  curriculares diferentes, mantendo a formulação consistente.
- Defina a **data de bloqueio** com alguma folga antes do fim do
  período letivo, para dar tempo aos estudantes de responder antes de
  serem efetivamente bloqueados.
- Se pretende reutilizar o mesmo conjunto de perguntas em várias
  disciplinas, construa-o uma vez e use **Exportar/Importar perguntas**.

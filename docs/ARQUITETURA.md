# Arquitetura Final - mod_satisfactionsurvey

Este documento consolida a arquitetura do plugin tal como implementada nas
17 partes de entrega, com diagramas em [Mermaid](https://mermaid.js.org/)
(renderizados nativamente pelo GitHub, GitLab e a maioria dos editores
Markdown modernos).

## 1. Diagrama de Componentes

```mermaid
graph TB
    subgraph Apresentação
        Pages["Páginas<br/>view · edit · pending · dashboard · reports · export"]
        Forms["Forms API<br/>mod_form · question_form · response_form · filter_form"]
        Output["output/<br/>renderer + renderables"]
        Templates["templates/<br/>26 Mustache"]
        AMD["amd/src/<br/>9 módulos ES6 + Chart.js"]
    end

    subgraph Aplicação
        Services["classes/service/<br/>survey_manager · question_builder · submission_service<br/>pending_service · blocking_service · statistics_service<br/>export_service · audit_service · rate_limiter"]
        Strategy["classes/question/<br/>12 tipos de pergunta (Strategy)"]
        External["classes/external/<br/>7 web services"]
    end

    subgraph Domínio
        Entities["classes/entity/<br/>survey · question · response · answer · completion_record"]
        VO["classes/entity/value/<br/>survey_status · question_type · audience · date_window"]
    end

    subgraph Dados
        Repos["classes/repository/<br/>4 interfaces + 4 implementações DML"]
        DB[("MySQL / MariaDB / PostgreSQL<br/>10 tabelas")]
    end

    subgraph Transversal
        Events["event/ + observer.php<br/>8 eventos"]
        Hooks["hook_callbacks.php<br/>before_footer_html_generation"]
        Tasks["task/<br/>4 scheduled/adhoc tasks"]
        Cache["cache/ + db/caches.php<br/>3 definições MUC"]
        Privacy["privacy/provider.php<br/>GDPR"]
        Backup["backup/moodle2/<br/>backup + restore"]
    end

    Pages --> Services
    Forms --> Services
    AMD -->|core/ajax| External
    External --> Services
    Services --> Strategy
    Services --> Entities
    Services --> Repos
    Repos --> Entities
    Entities --> VO
    Repos --> DB
    Output --> Templates
    Pages --> Output
    Services -.->|dispara| Events
    Events -.-> Cache
    Hooks -.-> Services
    Tasks -.-> Services
    Privacy -.-> Repos
    Backup -.-> DB
```

## 2. Diagrama Entidade-Relação

```mermaid
erDiagram
    SATISFACTIONSURVEY ||--o{ SATISFACTIONSURVEY_GROUP : "público-alvo"
    SATISFACTIONSURVEY ||--o{ SATISFACTIONSURVEY_QUESTION : "contém"
    SATISFACTIONSURVEY_QUESTION ||--o{ SATISFACTIONSURVEY_OPTION : "opções"
    SATISFACTIONSURVEY ||--o{ SATISFACTIONSURVEY_RESPONSE : "recebe"
    SATISFACTIONSURVEY_RESPONSE ||--o{ SATISFACTIONSURVEY_ANSWER : "contém"
    SATISFACTIONSURVEY_QUESTION ||--o{ SATISFACTIONSURVEY_ANSWER : "respondida em"
    SATISFACTIONSURVEY ||--o{ SATISFACTIONSURVEY_COMPLETED : "participação"

    SATISFACTIONSURVEY {
        int id PK
        int course FK
        string name
        int categoryid FK
        string courseunit
        int teacherid FK
        int status
        int opendate
        int blockdate
        int closedate
        int mandatory
        int singleresponse
        int anonymous
        int audience
        int availability
        int completionsubmit
    }
    SATISFACTIONSURVEY_GROUP {
        int id PK
        int surveyid FK
        int groupid FK
    }
    SATISFACTIONSURVEY_QUESTION {
        int id PK
        int surveyid FK
        string qtype
        string name
        int required
        int sortorder
        text config
    }
    SATISFACTIONSURVEY_OPTION {
        int id PK
        int questionid FK
        string label
        string value
        int sortorder
    }
    SATISFACTIONSURVEY_RESPONSE {
        int id PK
        int surveyid FK
        int userid "0 = anónimo"
        string anonhash
        string ip
        int timecreated
    }
    SATISFACTIONSURVEY_ANSWER {
        int id PK
        int responseid FK
        int questionid FK
        text value
        decimal numericvalue
    }
    SATISFACTIONSURVEY_COMPLETED {
        int id PK
        int surveyid FK
        int userid "SEMPRE real"
        int timecompleted
    }
```

> **Nota de anonimato:** `SATISFACTIONSURVEY_RESPONSE.userid` é `0` quando o
> inquérito é anónimo - nunca há ligação armazenada entre o conteúdo da
> resposta e a identidade. `SATISFACTIONSURVEY_COMPLETED.userid` é **sempre**
> o utilizador real, porque é essa tabela - nunca a de respostas - que
> sustenta a lógica de pendências e bloqueio.

`SATISFACTIONSURVEY_DISMISSAL`, `SATISFACTIONSURVEY_AUDIT` e
`SATISFACTIONSURVEY_RATELIMIT` (isoladas, por utilizador/ação) completam as
10 tabelas - omitidas do diagrama por não se relacionarem diretamente com o
agregado `survey`.

## 3. Máquina de Estados do Inquérito

```mermaid
stateDiagram-v2
    [*] --> DRAFT
    DRAFT --> OPEN: opendate atingida
    OPEN --> BLOCKING: blockdate atingida (mandatory=1)
    BLOCKING --> CLOSED: closedate atingida
    OPEN --> CLOSED: closedate atingida (sem blockdate)
    CLOSED --> [*]

    note right of BLOCKING
        Bloqueia disciplinas
        relacionadas para
        não-respondentes
    end note
    note right of CLOSED
        Por defeito deixa de
        bloquear (keepblockafterclose
        = 0). Configurável.
    end note
```

## 4. Fluxo do Estudante Bloqueado

```mermaid
sequenceDiagram
    participant U as Utilizador
    participant M as Moodle core
    participant O as observer/hook
    participant B as blocking_service
    participant P as pending_service

    U->>M: Login
    M->>O: evento user_loggedin
    O->>O: marca $SESSION->checkpending

    U->>M: Acede a qualquer página elegível
    M->>O: hook before_footer_html_generation
    O->>P: should_show_popup(userid)?
    P-->>O: sim
    O->>U: injeta AMD → Modal "Inquéritos Disponíveis"

    U->>M: Abre curso relacionado
    M->>M: require_login(course, cm)
    M->>B: after_require_login callback
    B->>P: is_course_blocked(userid, courseid)?
    P-->>B: sim
    B->>U: redirect blocked.php

    U->>M: Ver Inquéritos Pendentes → Responder
    M->>M: submit.php → submission_service
    M->>P: invalidate(userid)
    M->>P: count_pending(userid)
    alt ainda há pendentes
        M->>U: redirect pending.php
    else zero pendentes
        M->>B: unblock_user(userid)
        B->>U: redirect /my/ (sem logout)
    end
```

## 5. Estratégia de Tipos de Pergunta (Strategy + Registry)

```mermaid
classDiagram
    class question_type_interface {
        <<interface>>
        +get_name() string
        +add_form_element()
        +validate() array
        +normalise() string
        +numeric_value() float
        +export_for_template() stdClass
        +aggregate() array
    }
    class abstract_question_type {
        <<abstract>>
        #aggregate_numeric_values() array
        #numeric_values() array
    }
    class scale5
    class scale10
    class stars
    class likert
    class yesno
    class singlechoice
    class multichoice
    class dropdown
    class shorttext
    class longtext
    class comment
    class numeric

    question_type_interface <|.. abstract_question_type
    abstract_question_type <|-- scale5
    scale5 <|-- scale10
    scale5 <|-- stars
    abstract_question_type <|-- yesno
    abstract_question_type <|-- singlechoice
    singlechoice <|-- dropdown
    singlechoice <|-- likert
    abstract_question_type <|-- multichoice
    abstract_question_type <|-- shorttext
    shorttext <|-- longtext
    longtext <|-- comment
    abstract_question_type <|-- numeric

    class question_type_registry {
        -MAP array
        +get(qtype) question_type_interface
        +get_palette() array
    }
    question_type_registry ..> question_type_interface : cria
```

## 6. Índice de Ficheiros por Camada

Ver `PARTE-02-ESTRUTURA.md` para o inventário exaustivo de ficheiros; este
documento mantém-se como referência viva desde a Parte 2, sem alterações de
fundo - apenas dois ajustes de nomenclatura já assinalados nas Partes 3 e 6
(tabela `_completed` em vez de `_completion`; templates de página nomeados
igual às classes renderable).

# Loja Demo (DevZero1) — guia para quem trabalha no código

Demonstração do ERP + PDV da DevZero1, com dados fictícios de uma loja de moda infantil (veja "Modo demonstração" no README).
Laravel 13, Livewire 4, Bootstrap 5.3, MySQL 8. Derivado do sistema da Lelé Kids: os dados de clientes reais nunca entram aqui.
Interface, mensagens e documentação em **português do Brasil**. Visão geral e instalação: [README.md](README.md).

## Ambiente local (Windows)

- Ferramentas portáteis em `D:\LeleKids-Tools` (PHP 8.3, Composer, Node, Git, MySQL). Antes de qualquer comando:
  `. D:\LeleKids-Tools\env.ps1`. Não alterar o Windows nem `C:\xampp` (pertence a outro sistema).
- `php artisan serve --port=8010` sobe a demonstração em http://127.0.0.1:8010 (o MySQL é o mesmo da Lelé Kids, porta 3307).
- Testes: `php artisan test` (usa o banco MySQL `lojademo_test`). Estilo: `vendor\bin\pint`. Front: `npm run build`.

## Produção

Publicada na mesma VPS da Lelé Kids (Ubuntu 24.04, 1 GB RAM), com usuário de sistema, pool PHP-FPM e banco próprios.
Como a VPS é compartilhada, evitar processos pesados; a restauração diária roda de madrugada.

## Regras de arquitetura

- **Regras de negócio ficam em `app/Services`.** Componentes Livewire são finos: validam entrada e chamam o serviço.
- Erros de regra usam `App\Exceptions\BusinessRuleException` (mensagem exibida ao usuário) via trait `HandlesBusinessRules::attempt()`.
- **Dinheiro em centavos (inteiros)**: `App\Support\Money::toCents/fromCents`. Totais da venda só via `App\Support\SaleCalculator`.
- **Estoque físico só muda por `StockService`**, dentro de transação com `lockForUpdate`, travando variantes em ordem crescente de id.
- **Número de série**: produto com `tracks_serial` exige um número por unidade em toda movimentação (`StockService::register(..., serials:)`),
  e o `SerialService` muda o status da unidade na mesma transação. Saldo da loja = unidades "em estoque" da loja. Sem saldo negativo e fora do inventário por quantidade.
  A garantia (`warranty_months` do produto) é copiada para `sale_items.warranty_until` na venda.
- **Venda fracionada**: `products.unit` é `un`, `m` ou `kg` (`App\Support\Quantity`). Em `m`/`kg`, toda quantidade (estoque, vendas,
  movimentações, mínimo) é inteira em **milésimos**; o preço e o custo são por metro/quilo. Valor da linha só por `Quantity::amount`
  (o `SaleCalculator` recebe `unit`); em SQL, divida por `Quantity::scaleSql()` e conte peças com `Quantity::piecesSql()`.
  Exibir sempre com `formatQuantity()`/`Quantity::format`. A unidade é copiada para `sale_items.unit` e só muda sem movimentação.
  Fracionados não têm número de série nem entram na condicional.
- **NFC-e**: emitida pelo `NfceService` **depois** da transação da venda (a venda nunca depende da nota) e por meio da interface
  `Services\Fiscal\NfceGateway`, escolhida em `loja.fiscal.nfce_driver` (`NFCE_EMISSOR`; hoje só `simulador`, sem valor fiscal e só em
  homologação). `NfceBuilder` monta os dados num formato neutro e recusa antes de enviar o que a Secretaria da Fazenda rejeitaria.
  Uma nota por venda (`fiscal_documents`); o número só é reservado no envio, com trava na numeração da loja; nota "em processamento"
  é consultada antes de reenviar. Cancelar a venda cancela a nota (prazo em `nfce_cancel_minutes`, motivo com 15+ caracteres) ou a
  descarta; número reservado e não usado é inutilizado. CPF na nota fica só no documento fiscal e aparece mascarado fora do DANFE.
- **Fiscal (cadastro)**: dados de cada loja em `store_fiscal_settings`, só via `FiscalSettingsService`. CSC, certificado A1
  e senha usam o cast `encrypted` (dependem da `APP_KEY`: trocar a chave exige reenviar o certificado e o CSC), ficam em `$hidden`,
  nunca vão para a auditoria nem voltam para a tela, e são bloqueados no modo demonstração. CNPJ pode ser alfanumérico (`Support\Fiscal\Cnpj`).
  Tabelas e formatos em `Support\Fiscal\FiscalCodes`. Produto tem `ncm`, `cest`, `origin` e `tax_profile_id` (nulo = perfil padrão),
  validados por `ProductFiscalService::normalize`. `FiscalReadiness` diz o que falta para emitir.
- Registros históricos (`ActivityLog`, `StockMovement`, `VariantCostHistory`, `CashMovement`, `SerialNumberEvent`) usam a trait `Immutable`: corrigir com novo lançamento, nunca editar.
  Única exceção: o `ProductDeletionService` (só Administrador) apaga produto ou variação de teste que nunca teve venda, condicional,
  transferência, inventário nem número de série, junto com as movimentações, o custo e as entradas que ficarem vazias; a exclusão fica na auditoria.
- Ações relevantes são auditadas com `AuditLogger`.
- **Permissões**: catálogo em `config/loja.php` (`modules`, formato `modulo.operacao`), aplicadas com spatie/laravel-permission
  nas rotas (`can:`) e nos serviços. Permissão nova exige migração "grant" para os perfis existentes. Administrador tem acesso total via `Gate::before`.
- **Módulos opcionais** (`config/loja.php` `features`): `App\Support\Features`. Ligado = contratado (fora de `LOJA_RECURSOS_DESLIGADOS`,
  que só a DevZero1 altera) **e** permitido pelo segmento **e** não desligado pelo Administrador em Administração > Módulos
  (`feature_settings`, só via `FeatureSettingsService`, que audita e recusa desligar com pendências).
  Um módulo desligado nega as suas permissões a todos, **inclusive ao Administrador** (o `Gate::before` dele roda antes do do Administrador e do
  spatie, que por isso é registrado no `AppServiceProvider` e não pelo pacote). Rotas do módulo usam o middleware `recurso:<modulo>`.
  O que não passa por permissão (forma de pagamento crediário, emissão de NFC-e, campos do produto) consulta `Features::enabled()`.
  As permissões continuam no banco: religar o módulo devolve o acesso que cada perfil tinha.
- Ações sensíveis de Vendedor (cancelamento, devolução, desconto acima do limite) pedem autorização de gerente (`SupervisorAuthorization`).
- Imagens de produto são servidas por `MediaController` em `/media/{path}` (sem `storage:link`).
- LGPD: não exportar CPF; neutralizar fórmulas em CSV; dados de clientes só com permissão `clientes.*`.
- **Consentimento de marketing só muda por `ConsentService`**, que grava o histórico imutável (`customer_consents`) e descarta mensagens pendentes ao revogar.
  Campanhas e automações só alcançam clientes com consentimento no canal (`Customer::scopeReachableBy`).
- Financeiro: cada pagamento de venda vira `receivables` pelo `ReceivableService`, chamado dentro da transação da venda.
  A taxa e o prazo da forma de pagamento são copiados no momento da venda. Cancelar a venda cancela os recebíveis.
  Reembolso de devolução por qualquer forma (exceto vale) gera conta paga na categoria de sistema `devolucoes`.
  O resultado (`FinanceReports::result`) exclui as categorias `mercadorias` (o custo já entra pelo CMV) e `devolucoes`.
  A loja não vende fiado: as contas a receber são só das vendas.
- Marketing: as mensagens ficam em `marketing_messages`, com uma `dedupe_key` única. E-mails saem pelo agendador (`MarketingEmailSender`, limite por hora).
  WhatsApp **não usa API**: a loja envia manualmente pela fila (links wa.me). Não automatizar o envio de WhatsApp por meios não oficiais.

## Livewire 4 — armadilhas conhecidas

- Não usar `$attributes` como variável de view (reservada pelo Blade).
- Para enviar ao sair do campo: `wire:model.live.blur` (`.blur` sozinho não envia).

## Interface

Tema escuro (`data-bs-theme="dark"`, Poppins) com uma folha por marca, escolhida em `LOJA_MARCA` (`App\Support\Brand`, `config/loja.php` `brands`):
`resources/scss/devzero1.scss` (padrão: azul-marinho, degradês azul #1677FF → ciano #00C8FF) e `resources/scss/lelekids.scss`
("Noite": roxo escuro, magenta #EF0579 → roxo, logo sobre placa branca). Os temas só definem cores; a estrutura fica em `_base.scss`,
que usa as variáveis do tema (não reutilizar nomes de variáveis do Bootstrap). Logos e favicon em `public/images/marcas/<marca>`.
Marca nova: folha em `resources/scss`, entrada em `vite.config.js`, pasta de logos e item em `brands`.
Telas novas usam `.card`, `.btn-primary` e os componentes Blade de `resources/views/components`.
Testar em 390 px e 820 px de largura: nada pode estourar horizontalmente.

## Forma de trabalho

- Desenvolvimento em fases; ao fim de cada fase, parar para revisão do dono do projeto.
- Toda mudança acompanha testes em `tests/Feature` e deve manter a suíte inteira passando.

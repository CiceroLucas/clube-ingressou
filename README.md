# Ingressou

Um clube de assinaturas de cinema com Laravel 13, Vue 3, TypeScript, SQLite e Redis. O cliente escolhe um filme, bloqueia a poltrona por cinco minutos, usa um crédito e pode levar um acompanhante pagando metade do ingresso. Os ingressos têm QR Code individual e validação exclusiva para atendentes.

Interface em português, responsiva, com catálogo, busca, filtros, carteira, ingressos digitais, assinatura e benefícios. O Vue consome endpoints JSON da API Laravel; o Inertia entrega a página inicial e a sessão autenticada.

A visão geral usa Embla Carousel nos destaques e na faixa de filmes, com navegação por setas, teclado e gestos. Os ícones da interface vêm de `@lucide/vue`, com importação apenas dos componentes utilizados. O tema claro e a fonte Bricolage Grotesque são compartilhados por todas as telas.

## Telas

Capturas da aplicação em execução com os dados de demonstração.

**Visão geral do assinante**

![Visão geral com carrossel de destaques, saldo de ingressos, assinatura e filmes em cartaz](docs/screenshots/desktop.webp)

<details>
<summary>Catálogo, reserva de assentos e ingressos</summary>

**Filmes em cartaz**

![Catálogo de filmes com busca e filtros de gênero e formato](docs/screenshots/catalog.webp)

**Reserva de assentos**

![Mapa da sala com seleção de poltrona e contagem do bloqueio temporário](docs/screenshots/seats.webp)

**Meus ingressos**

![Lista de ingressos do assinante com filme, sessão, sala e poltrona](docs/screenshots/tickets.webp)

**Ingresso digital**

![Ingresso digital com QR Code, filme, horário, sala e poltrona](docs/screenshots/ticket.webp)

</details>

<details>
<summary>Planos e benefícios</summary>

**Minha assinatura**

![Assinatura atual e comparação entre os planos Pipoca, Cineasta e IMAX VIP](docs/screenshots/plans.webp)

**Meus benefícios**

![Benefícios de acompanhante, acúmulo de créditos, combo mensal e assentos especiais](docs/screenshots/benefits.webp)

</details>

<details>
<summary>Login, cadastro e versão móvel</summary>

**Entrar**

![Formulário de login com e-mail e senha](docs/screenshots/login.webp)

**Criar conta**

![Formulário de cadastro com nome, e-mail, senha e confirmação](docs/screenshots/register.webp)

**Visão geral no celular**

<img src="docs/screenshots/mobile.webp" alt="Visão geral em tela móvel com navegação recolhida e carrosséis responsivos" width="320" />

</details>

<details>
<summary>Atendimento e leitura do QR Code</summary>

![Tela de atendimento com leitura de QR Code sem selecionar sessão, resgate de combo e consulta da bomboniere](docs/screenshots/gate.webp)

</details>

## Começar com Docker Compose

Requisitos: Docker Engine ou Docker Desktop com Compose v2. As portas 8000 e, na instalação nativa, 5173 devem estar livres.

```bash
cp .env.example .env
docker compose build
```

No PowerShell, use `Copy-Item .env.example .env` em lugar de `cp`. Gere uma chave:

```bash
docker compose run --rm --no-deps app php artisan key:generate --show
```

Copie **o valor completo `base64:...`** retornado para `APP_KEY=` no `.env`. A chave precisa ser a mesma em todos os serviços e persistir entre reinicializações: ela protege sessões e o conteúdo dos ingressos.

```bash
docker compose up -d
docker compose logs -f app queue
```

Acesse **http://localhost:8000**. O serviço `app` executa migrations e um seeder idempotente antes de iniciar. `queue` processa webhooks e estornos; `scheduler` libera reservas expiradas e recupera eventos pendentes; `redis` fornece o lock compartilhado. SQLite, storage e Redis têm volumes persistentes. Redis não expõe uma porta pública.

O Dockerfile usa estágios separados para compilar o Vue e instalar o PHP, sem precisar de Node ou Composer na máquina. O servidor Artisan serve o ambiente de desenvolvimento; para implantação pública, substitua-o por um servidor de aplicação adequado, configure TLS e desative o modo de demonstração.

```bash
docker compose down             # mantém os dados
docker compose up -d --build    # aplica alterações de código
```

`docker compose down -v` apaga os volumes, incluindo banco e dados do clube. Use apenas se quiser reiniciar a demonstração.

## Executar sem Docker

Requisitos: PHP **8.4.1+**, Composer 2, Node **22.12+** ou 24, npm e extensões PHP `pdo_sqlite`, `sqlite3`, `mbstring`, `openssl`, `curl`, `fileinfo`, `intl` e `dom`.

```bash
cp .env.example .env
composer install
npm ci
php artisan key:generate
php artisan migrate --seed
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Crie `database/database.sqlite` vazio se o instalador solicitar. Em terminais adicionais:

```bash
php artisan queue:work --tries=5 --timeout=100
php artisan schedule:work
```

Para desenvolver com HMR, execute `npm run dev` em vez do build. O `.env.example` usa `CACHE_STORE=file`, que oferece locks atômicos em uma única máquina e dispensa a extensão Redis. No Compose, `CACHE_STORE=redis` e `REDIS_HOST=redis` são configurados automaticamente. Aplicação, worker e scheduler precisam usar o mesmo banco e o mesmo cache.

## Explorar a demonstração

A página inicial permite explorar os filmes e planos sem entrar em uma conta. Use **Entrar** no cabeçalho para acessar sua conta ou **Criar conta** para cadastrar nome, e-mail e senha (mínimo de 8 caracteres, com confirmação). O cadastro autentica o cliente e apresenta os planos; os créditos são liberados após o pagamento da assinatura. A sessão é mantida ao atualizar a página.

Com `APP_ENV=local` e `CINEMA_DEMO=true`, o seeder disponibiliza estas contas. Entre explicitamente para resgatar ingressos com o saldo demonstrativo, abrir QR Codes e testar reservas sem chaves de pagamento:

| Conta | E-mail | Senha |
| --- | --- | --- |
| Assinante Cineasta | `ana@ingressou.test` | `cinema123` |
| Atendente / Catraca | `atendente@ingressou.test` | `cinema123` |

Abra o menu do avatar para **Sair** ou **Trocar de conta**. Sair invalida a sessão e retorna à página pública; atualizar a página mantém você desconectado, inclusive na demonstração. O login de atendente habilita **Atendente / Catraca**. A conta demonstrativa não representa uma assinatura no Stripe; ela usa o identificador local `demo_ana`.

Para testar um ciclo real no Stripe Test Mode, cadastre uma **nova conta** na interface e assine um plano com as chaves de teste configuradas. Os usuários de exemplo só são criados pelo seeder em `local`/`testing`. O catálogo é fictício, usa sessões relativas à data do seed e pode ser renovado com `php artisan db:seed`.

## Planos e regras do domínio

Todos os valores monetários são inteiros em centavos; a moeda é BRL. A sessão do catálogo custa R$ 40,00, portanto o acompanhante custa R$ 20,00.

| Plano | Mensalidade | Ingressos | Benefícios |
| --- | --- | --- | --- |
| Pipoca | R$ 29,90 | 2 por ciclo, apenas 2D | 10% em pipoca/refrigerante |
| Cineasta | R$ 49,90 | 4 por ciclo, 2D ou 3D | Acumula até 2 não usados por um ciclo |
| IMAX VIP | R$ 79,90 | 1 resgate por dia, 2D/3D/IMAX | VIP/D-BOX e 1 combo mensal |

Todos os planos concedem 50% no ingresso de **um acompanhante por reserva**. A API aceita de 1 a 2 poltronas e utiliza exatamente um crédito por pedido. O IMAX VIP limita o dia **da sessão em America/Sao_Paulo**, inclusive para pedidos que ainda aguardam pagamento. Créditos não autorizam uma sessão em formato não permitido. VIP/D-BOX são exclusivos do plano premium, inclusive para o acompanhante.

O saldo mensal do Cineasta pode chegar a 6: `4 + min(saldo anterior, 2)`. O acúmulo é recalculado a cada ciclo; não há crescimento ilimitado. O plano premium representa ingressos ilimitados com `credits=null`, sem saldo artificial. A carteira registra o ciclo pago também para o premium.

O cupom do combo tem código único, validade e uso único. Somente o atendente pode consumi-lo, mediante plano premium ainda ativo. Na bomboniere, o atendente consulta os 10% do Pipoca por e-mail do cliente; a API calcula preços e desconto no servidor, sem confiar em totais enviados pelo navegador. O catálogo de demonstração custa R$ 15,00 por pipoca e R$ 10,00 por refrigerante. A consulta não inclui processamento de venda ou estoque da bomboniere.

## Configurar Stripe Test Mode

1. Abra sua conta Stripe no modo de teste/sandbox.
2. Configure as chaves no `.env`:

```dotenv
STRIPE_KEY=pk_test_...
STRIPE_SECRET=sk_test_...
STRIPE_WEBHOOK_SECRET=whsec_...
STRIPE_PRICE_PIPOCA=price_...
STRIPE_PRICE_CINEASTA=price_...
STRIPE_PRICE_IMAX_VIP=price_...
```

3. Crie ou consulte o catálogo com o comando abaixo:

```bash
php artisan stripe:catalog
# Docker:
docker compose exec app php artisan stripe:catalog
```

O comando cria Products e Prices mensais em BRL e imprime as três variáveis `STRIPE_PRICE_*`. Copie-as para o `.env`. `lookup_key` permite reutilizar preços existentes ao repetir o comando. Nenhuma chave secreta é exibida ou enviada ao Vue. O gateway rejeita chaves que não comecem por `sk_test_`, e o webhook rejeita eventos `livemode=true`.

4. Ative o **Customer Portal** no Dashboard Stripe, em teste, permitindo atualização do cartão, download de faturas e cancelamento. O botão **Gerenciar assinatura** cria uma sessão oficial do Billing Portal.
5. Para testar upgrades/downgrades pela interface, utilize **Minha assinatura**. A API altera o item da assinatura com `proration_behavior=always_invoice` e `payment_behavior=error_if_incomplete`: a troca aplica imediatamente a diferença proporcional e é rejeitada se o pagamento exigir ação adicional ou falhar. Nesse caso, atualize o cartão pelo portal e tente novamente. Não há fluxo de autenticação adicional de cartão na troca de plano.
6. Alterações de plano feitas no portal também são reconciliadas por webhook. Configure a política de proration do portal conforme a política desejada.

Após alterar `.env`, reinicie os processos. No Docker, recrie os serviços para atualizar `env_file`:

```bash
docker compose up -d --force-recreate app queue scheduler
```

A integração HTTP fixa `Stripe-Version: 2025-03-31.basil`. O parser aceita a referência moderna `invoice.parent.subscription_details.subscription`, além do campo legado, e lê os períodos do item da assinatura. Configure a versão correspondente no destino de webhook.

### Stripe CLI e teste local

Instale a [Stripe CLI](https://docs.stripe.com/stripe-cli), faça login e encaminhe os eventos:

```bash
stripe login
stripe listen --forward-to http://localhost:8000/api/stripe/webhook
```

Copie o segredo `whsec_...` que o listener imprimir para `STRIPE_WEBHOOK_SECRET`. Ele é específico do listener, diferente do segredo de um endpoint no Dashboard. Reinicie os processos após configurar. O comando CLI roda no host, enquanto Laravel pode rodar no Docker.

Para simular entregas:

```bash
stripe trigger invoice.paid
stripe trigger invoice.payment_failed
stripe trigger customer.subscription.updated
```

Os fixtures genéricos criam clientes que podem não corresponder a um usuário local; nesses casos são recebidos e ignorados. Para validar o domínio completo, **assine pela interface com uma nova conta**, acompanhe seus IDs no Dashboard e use **Test Clocks** do Stripe para avançar o ciclo. Isso testa o relacionamento entre Customer, Price, Subscription e usuário, inclusive acúmulo e Dunning. Para reenviar um evento real, use a opção de reenvio no Workbench/CLI ou o comando de replay local abaixo.

Cartão de teste com aprovação: `4242 4242 4242 4242`, validade futura e CVC de 3 dígitos. Consulte os [cartões de teste oficiais](https://docs.stripe.com/testing) para falhas e autenticação. Nenhuma cobrança real é aceita por este projeto.

## Arquitetura de webhooks e Dunning

```mermaid
sequenceDiagram
    actor Cliente
    participant Vue
    participant API as Laravel API
    participant Stripe
    participant Banco as SQLite
    participant Worker
    Cliente->>Vue: Escolhe um plano
    Vue->>API: POST /api/subscription/checkout
    API->>Stripe: Checkout hospedado
    Stripe-->>Cliente: Pagamento e retorno ao clube
    Stripe->>API: Webhook assinado
    API->>API: Valida HMAC, timestamp e Test Mode
    API->>Banco: Persiste event.id único
    API-->>Stripe: 200 recebido
    API->>Worker: ProcessStripeEvent
    Worker->>Stripe: Consulta assinatura atual
    Worker->>Banco: Transação protegida por lock
    Note over Worker,Banco: Reconcilia status, saldo e benefícios uma vez por ciclo
    Vue->>API: Consulta os benefícios confirmados
```

O retorno do Checkout nunca concede ingressos. O endpoint verifica a assinatura HMAC-SHA256 do **corpo bruto**, tolera até 5 minutos e aceita múltiplas assinaturas `v1` para rotação de segredo. O evento fica salvo antes de ser enfileirado. `event.id` único e `processed_at` protegem contra entregas duplicadas; o ciclo pago da carteira protege contra faturas distintas do mesmo ciclo.

| Evento | Efeito |
| --- | --- |
| `invoice.paid` | Consulta a assinatura atual; em criação/renovação paga, renova a carteira e o combo uma vez por ciclo. Faturas de proration não renovam a carteira. |
| `invoice.payment_failed` | Reconcilia a assinatura em `past_due`, bloqueando novas reservas, resgates e validação de ingressos. |
| `customer.subscription.created/updated` | Atualiza plano, status, período e cancelamento agendado; ajusta a franquia preservando os ingressos usados. Não libera um ciclo não pago. |
| `customer.subscription.deleted` | Sincroniza o cancelamento e revoga o acesso. |
| `payment_intent.succeeded` | Confirma o pedido misto após verificar moeda, valor, assentos, assinatura e expiração. |
| `payment_intent.canceled` | Libera poltronas e devolve o crédito reservado, se ainda pertencer ao ciclo pago. |

O worker consulta o estado atual da assinatura e da fatura em vez de confiar apenas no snapshot de eventos antigos. Assim, uma falha atrasada da mesma fatura que já foi paga não reativa o Dunning. Um lock de reconciliação ordena leitura e aplicação entre workers. O Dunning financeiro (tentativas, e-mails e cancelamento por falha) é configurado no Stripe Billing; a aplicação aplica o bloqueio de acesso. Ao regularizar a fatura, o estado volta a `active`, sem duplicar créditos de um ciclo já concedido.

Upgrades/downgrades ajustam `saldo=max(0, franquia_destino + acúmulo_permitido - usados)`. Alternar repetidamente os planos não cria créditos. O uso em reservas pendentes integra esse total. A mudança de plano invalida a confirmação de um pedido misto criado sob regras anteriores; eventual pagamento tardio é estornado.

Jobs tentam novamente com backoff. Eventos persistidos e não processados são reenfileirados a cada 5 minutos. Depois de corrigir uma configuração ou falha externa:

```bash
php artisan queue:failed
php artisan queue:retry all
php artisan stripe:replay evt_...
```

### Estados da assinatura

```mermaid
stateDiagram-v2
    [*] --> incomplete: Checkout iniciado / assinatura criada
    incomplete --> active: invoice.paid confirmado
    incomplete --> canceled: Cancelamento
    active --> active: Renovação paga ou troca de plano
    active --> past_due: invoice.payment_failed
    past_due --> past_due: Nova tentativa sem sucesso
    past_due --> active: Pagamento regularizado
    past_due --> canceled: Política de Dunning / cancelamento
    active --> canceled: Cancelamento efetivado
    canceled --> [*]
```

Os estados adicionais do Stripe (`unpaid`, `incomplete_expired`, `paused`, `trialing`) são preservados no banco, mas não concedem acesso nesta implementação. Cancelar ao final do período mantém o acesso enquanto o status continuar `active` e o período pago não vencer.

## Concorrência, reserva e checkout misto

SQLite não implementa `SELECT ... FOR UPDATE`. Por isso, `CinemaTransaction` combina um **lock atômico compartilhado** `cinema:write` com uma transação; o `lockForUpdate()` permanece nas consultas para uma possível migração para PostgreSQL/MySQL. No Compose, Redis atende todos os processos. SQLite usa WAL, `busy_timeout=5000` e transações `IMMEDIATE`. O lock global privilegia correção; para grande escala, particione locks por sessão/carteira e migre o banco.

1. `HoldSeats` bloqueia a seleção por 5 minutos. Outra pessoa recebe HTTP 409. Repetir a requisição não estende a reserva. Alterar a seleção libera os assentos removidos.
2. `CreateOrder` valida formato, saldo, plano, titular e validade. Separa um crédito imediatamente, impedindo que dois pedidos gastem o mesmo saldo.
3. Com uma poltrona, o pedido gratuito é confirmado em transação. Com duas, fica pendente, e o Stripe PaymentIntent cobra somente o acompanhante. O formulário usa Stripe Elements; a aplicação não recebe dados do cartão.
4. O webhook confirma o PaymentIntent e emite os dois ingressos na mesma transação. O cliente consulta o status; nunca declara um pedido pago.
5. Expiração ou cancelamento devolvem o crédito **uma vez** e liberam os assentos. Devoluções de um ciclo antigo não aumentam a carteira do ciclo atual.
6. Se o pagamento chegar depois da expiração, cancelamento ou perda de elegibilidade, a Action não emite ingressos. Um job durável pede estorno com chave de idempotência `refund-{order}` e grava `refunded`. Falhas de estorno seguem o retry da fila.

O scheduler e cada nova tentativa de reserva limpam bloqueios vencidos. Se o worker estiver parado, o cliente continua aguardando a confirmação; mantenha worker e scheduler ativos ao testar pagamentos. Uma falha de cartão permite repetir a tentativa dentro da mesma reserva; o crédito é liberado no cancelamento ou na expiração.

## QR Code e atendimento

`ConfirmOrder` gera um token aleatório, armazena SHA-256 em `qr_code_hash` e o conteúdo original com o cast `encrypted` do Laravel. O Vue gera o QR localmente com `qrcode`, sem enviar o token a serviços de imagem. Apenas o titular recebe o conteúdo no endpoint autenticado. A unicidade de `session_seat_id` impede emissão dupla para uma poltrona.

Na tela do atendente, basta ler o QR Code com um scanner USB configurado para finalizar com Enter, ou colar seu conteúdo no campo. O campo recebe foco automaticamente e fica pronto para a próxima leitura após cada tentativa. Não há seleção de sessão: `POST /api/tickets/check-in` recebe apenas `{ "qr": "ingressou:…" }`, identifica o ingresso pelo hash e obtém sua sessão e poltrona no banco. Ao autorizar, a tela exibe filme, sala, horário e poltrona. O formulário aceita scanners de teclado; captura pela câmera não está incluída. A API verifica permissão de atendente, poltrona ocupada, assinatura ativa, horário da sessão identificada e ausência de check-in anterior. A janela de entrada começa 1 hora antes da sessão e termina ao final do filme. A atualização é atômica; o segundo uso recebe HTTP 409.

## Organização do código

```text
app/
  Actions/Billing/SyncSubscription.php
  Actions/Cinema/                 # Hold, Create, Confirm, Release, Expire, CheckIn
  Http/Controllers/               # JSON API, autenticação, painel e webhook
  Jobs/                          # ProcessStripeEvent, RefundOrder
  Models/                        # Eloquent e relacionamentos
  Services/StripeGateway.php      # HTTP, Test Mode e idempotência
  Support/CinemaTransaction.php   # Lock compartilhado + transação
config/cinema.php                # Catálogo e regras centralizadas
database/migrations/             # Esquema, índices, FKs e reversão
database/seeders/DatabaseSeeder.php
resources/js/
  pages/Ingressou.vue             # Área do clube
  components/                    # Filmes, assentos, pagamento, ingresso e modal
  lib/api.ts                     # JSON, CSRF e formatação
  types/cinema.ts                 # Contratos TypeScript
resources/css/ingressou.css       # Interface responsiva
routes/web.php                  # API de mesma origem com sessão/CSRF
routes/api.php                  # Webhook sem sessão/CSRF, autenticado pela assinatura
routes/console.php              # Catálogo Stripe e tarefas agendadas
tests/Feature/CinemaTest.php     # Invariantes do domínio
compose.yaml
Dockerfile
```

Tabelas: `users`, `subscriptions`, `ticket_wallets`, `movies`, `rooms`, `sessions`, `session_seats`, `orders`, `tickets`, `benefit_coupons`, `stripe_events`. As sessões HTTP do Laravel usam `http_sessions`, evitando conflito com as sessões de cinema. Datas são armazenadas em UTC e exibidas em São Paulo.

### API principal

| Método | Rota | Objetivo |
| --- | --- | --- |
| GET | `/api/dashboard` | Catálogo e dados da conta autenticada |
| POST | `/api/register`, `/api/login`, `/api/logout` | Autenticação por cookie seguro de sessão |
| POST | `/api/subscription/checkout` | Adesão via Checkout |
| POST | `/api/subscription/change` | Troca de plano com proration |
| POST | `/api/subscription/portal` | Autoatendimento no Billing Portal |
| GET | `/api/sessions/{session}/seats` | Mapa e disponibilidade |
| POST / DELETE | `/api/sessions/{session}/hold` | Bloquear/liberar seleção |
| POST | `/api/sessions/{session}/orders` | Criar resgate/pedido misto |
| POST | `/api/orders/{order}/pay` | Preparar PaymentIntent e Elements |
| GET / DELETE | `/api/orders/{order}` | Consultar/cancelar pedido do titular |
| POST | `/api/tickets/check-in` | Validar QR, exclusivo de atendente |
| POST | `/api/coupons/redeem` | Consumir combo, exclusivo de atendente |
| POST | `/api/snacks/quote` | Calcular desconto da bomboniere, exclusivo de atendente |
| POST | `/api/stripe/webhook` | Receber eventos assinados |

As rotas de conta exigem autenticação, verificam propriedade dos pedidos e aplicam CSRF. O helper Vue atualiza o token após login, cadastro e logout. Login e cadastro têm rate limit próprio; as demais rotas têm limite geral. E-mails são normalizados para minúsculas e senhas são armazenadas com hash. O cadastro não concede privilégios de atendente nem créditos de assinatura.

## Verificação

```bash
php artisan test
npm run types:check
npm run build
```

Os testes usam SQLite em memória e mocks HTTP/fila: não precisam de Stripe, Redis ou rede. Cobrem cadastro, login, validação de credenciais, e-mail duplicado, logout, CSRF, limites de tentativas, disputa de assento, TTL, saldo, pedido misto, inadimplência, permissões de plano, resgate diário VIP, renovação e acúmulo, proration, cupons, assinatura do webhook, propriedade de pedido, QR e pagamento tardio.

Há também uma verificação de navegador sem dependências adicionais: com o servidor local e os dados de demonstração disponíveis, execute `node scripts/browser-smoke.mjs`. O script usa Chrome headless via CDP; defina `CHROME_PATH` se ele não estiver no caminho padrão do Windows e `APP_TEST_URL` para outra URL. Verifica login, senha incorreta, cadastro, confirmação de senha, persistência da sessão, logout, navegação, carrosséis, reserva/liberação, QR, planos, mobile e a tela de atendimento. Ele cria uma conta de teste com e-mail único no banco local. As capturas ficam em `storage/app/qa`. O navegador é encerrado ao final.

Para atualizar as imagens deste README, mantenha o servidor local em execução e use:

```bash
node scripts/browser-smoke.mjs --docs
```

Esse modo executa a mesma verificação e grava as capturas em WebP em `docs/screenshots`, com fontes e imagens carregadas e sem avisos transitórios. O perfil do navegador continua em `storage/app/qa`, fora do versionamento. Inclua as imagens atualizadas junto com as alterações da interface.

O teste automatizado de negócio não substitui a validação ponta a ponta com Stripe CLI e Test Clocks na sua conta. As chaves ficam fora do repositório; sem elas, o catálogo e resgates de demonstração funcionam, e ações financeiras informam a configuração necessária.

## Referências e imagens

- [Webhooks de assinaturas Stripe](https://docs.stripe.com/billing/subscriptions/webhooks)
- [Proration](https://docs.stripe.com/billing/subscriptions/prorations)
- [Atualizações e falhas de pagamento](https://docs.stripe.com/billing/subscriptions/pending-updates)
- [Verificação e entrega de eventos](https://docs.stripe.com/webhooks)
- [Locks atômicos Laravel](https://laravel.com/docs/13.x/cache#atomic-locks)

Pôsteres demonstrativos de Duna, Pobres Criaturas, Oppenheimer e Aranhaverso: TMDB. Pôster de Interestelar: Original Film Art. Cena de Duna: Film Stories/Warner Bros. Os arquivos estão em `public/images` para evitar dependência de hotlink. São imagens promocionais dos respectivos titulares, usadas como material de demonstração; substitua-as por mídia licenciada no seu catálogo público.

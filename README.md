# Kestrel

Monitor de alterações em páginas web construído com Laravel 13, Nuxt 3, PostgreSQL 16 e Redis 7.

O projeto foi criado para praticar processamento assíncrono com filas e agendamento, proteção contra SSRF em requisições externas, extração de conteúdo HTML com seletores CSS, cálculo de diff e envio de webhooks. Você cadastra uma URL, escolhe opcionalmente um seletor CSS e o intervalo de verificação, e o sistema coleta snapshots periódicos, calcula o diff linha a linha quando o conteúdo muda e dispara alertas.

## Stack

- **API:** Laravel 13, PHP 8.4, Symfony DomCrawler e CSS Selector, `sebastian/diff`
- **Banco e fila:** PostgreSQL 16 e Redis 7
- **Frontend:** Nuxt 3, TypeScript e Tailwind CSS
- **Infraestrutura:** Docker Compose e GitHub Actions

## Decisões técnicas

- **Extração de conteúdo:** o `ContentExtractor` remove tags `<script>`, `<style>` e `<noscript>` antes de ler o texto do seletor configurado, ou do `body` quando nenhum seletor é informado. O texto passa por normalização de quebras de linha, espaços duplicados e linhas vazias antes de gerar o hash SHA-256, evitando falsos positivos por mudanças apenas na formatação do HTML.
- **Cálculo de diff:** o `DiffService` usa `sebastian/diff` nas linhas normalizadas e salva o resultado em `snapshots.diff_payload` como `jsonb` no PostgreSQL, com `summary` de linhas adicionadas e removidas e `lines` tipadas como `unchanged`, `added` ou `removed`. Quando o hash não muda, nenhum snapshot novo é gravado.
- **Proteção contra SSRF:** o `UrlValidator` aceita apenas `http` e `https` e bloqueia `localhost` e faixas privadas, reservadas, loopback e link-local tanto em IPs literais quanto na resolução DNS. A validação roda ao salvar via `SafeUrl`, antes de cada coleta HTTP, a cada salto de redirect em `CheckMonitorJob` e antes do disparo de webhooks em `SendWebhookAlertJob`.
- **Filas e scheduler no Redis:** o comando `kestrel:dispatch-due-monitors` roda a cada minuto sem sobreposição e enfileira `CheckMonitorJob` no Redis para monitores ativos vencidos. O job usa `$tries = 1` para não duplicar o contador de `consecutive_failures` no mesmo ciclo; ao atingir 5 falhas seguidas, o monitor muda para `failing` e pode ser reativado via `PATCH`.
- **Webhooks com retry:** quando uma mudança é detectada, o evento `MonitorChanged` aciona `DispatchWebhookAlert`, que despacha `SendWebhookAlertJob` com até 3 tentativas e backoff de 10s, 60s e 300s. URLs inseguras falham de imediato sem retry. Todo envio concluído ou com falha definitiva fica registrado em `alert_logs`.

## Endpoints `/api/v1`

| Método | Rota | Descrição |
| :--- | :--- | :--- |
| `GET` | `/api/v1/monitors` | Lista paginada de monitores ordenados por `created_at DESC` |
| `POST` | `/api/v1/monitors` | Cria um novo monitor com validação de intervalo e SSRF |
| `GET` | `/api/v1/monitors/{monitor}` | Retorna os detalhes de um monitor |
| `PATCH` | `/api/v1/monitors/{monitor}` | Atualiza campos e alterna status entre `active` e `paused` |
| `DELETE` | `/api/v1/monitors/{monitor}` | Remove o monitor e seus snapshots e alertas em cascata |
| `POST` | `/api/v1/monitors/{monitor}/check` | Enfileira uma verificação imediata e retorna `202 Accepted` |
| `GET` | `/api/v1/monitors/{monitor}/snapshots` | Lista paginada de snapshots com `diff_summary` |
| `GET` | `/api/v1/monitors/{monitor}/snapshots/{snapshot}` | Retorna o snapshot completo com `extracted_text` e `diff_payload` |
| `GET` | `/api/v1/monitors/{monitor}/alerts` | Lista paginada do histórico de alertas ordenados por `sent_at DESC` |

## Como rodar localmente

### Modo desenvolvimento

Sobe apenas PostgreSQL 16 e Redis 7 via Docker, deixando API e frontend rodando localmente:

```bash
docker compose up -d
```

Na pasta `api/`:

```bash
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate
php artisan serve
```

Em outros dois terminais dentro de `api/`, rode o worker e o scheduler:

```bash
php artisan queue:work redis
php artisan schedule:work
```

Na pasta `web/`:

```bash
cp .env.example .env
npm install
npm run dev
```

A API fica disponível em `http://localhost:8000` e o frontend em `http://localhost:3000`. As portas do PostgreSQL e do Redis podem ser alteradas pelas variáveis `DB_PORT` e `REDIS_PORT`.

### Stack completa com Docker

Para subir PostgreSQL, Redis, API, worker, scheduler e frontend de uma vez:

```bash
docker compose --profile full up -d --build
```

## Testes e verificação

Na API:

```bash
cd api
./vendor/bin/pint --test
php artisan test
```

No frontend:

```bash
cd web
npx nuxi typecheck
npm run build
```

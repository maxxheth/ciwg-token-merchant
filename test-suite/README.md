# CIWG Token Merchant — Interactive Ledger Test Suite

A **dockerized Python test harness** that demonstrates the integrity of the
double-entry, zero-trust, hash-chained AI token ledger via its HMAC-authenticated
API.

## What It Tests

| Phase | Test | What It Proves |
|-------|------|----------------|
| 1 | Reject invalid HMAC | API rejects missing, wrong, and expired signatures |
| 1 | Accept valid HMAC | Correctly-signed requests pass through |
| 2 | Baseline chain integrity | Hash chain starts healthy |
| 2 | Baseline balance | Wallet balance is readable |
| 3 | Record transaction | Double-entry token usage works |
| 3 | Balance verification | Balance decreases by exact amount |
| 4 | Post-tx chain check | New block added, chain still healthy |
| 5 | Rapid transactions (×5) | Concurrent writes stay consistent |
| 6 | Final integrity | Full chain verification after all mutations |

## Prerequisites

1. The Laravel application must be running (via `./vendor/bin/sail up`)
2. An API client must be created:

```bash
./vendor/bin/sail artisan ledger:create-client "Test Runner"
```

Save the **Key** and **Secret** from the output.

3. Get the account UUIDs by running:

```bash
./vendor/bin/sail artisan tinker --execute="
    echo 'WALLET_ID=' . \App\Models\Account::where('type', 'asset')->whereNotNull('user_id')->first()?->id . PHP_EOL;
    echo 'REVENUE_ID=' . \App\Models\Account::where('name', 'System Revenue')->first()?->id . PHP_EOL;
"
```

## Quick Start

### Option A: Docker Compose (recommended)

1. Copy `.env.example` to `.env` inside `test-suite/` and fill in your values
2. Run:

```bash
cd test-suite
docker compose up --build
```

### Option B: Docker Run

```bash
cd test-suite

docker build -t ciwg-test-suite .

docker run --rm \
  --add-host=host.docker.internal:host-gateway \
  -e API_BASE_URL=http://host.docker.internal:8000 \
  -e CLIENT_KEY=your_key_here \
  -e CLIENT_SECRET=your_secret_here \
  -e WALLET_ID=wallet_uuid_here \
  -e REVENUE_ID=revenue_uuid_here \
  ciwg-test-suite
```

### Option C: Run locally (no Docker)

```bash
cd test-suite
pip install -r requirements.txt

export API_BASE_URL=http://localhost:8000
export CLIENT_KEY=your_key_here
export CLIENT_SECRET=your_secret_here
export WALLET_ID=wallet_uuid_here
export REVENUE_ID=revenue_uuid_here

python test_ledger.py
```

## Environment Variables

| Variable | Description |
|----------|-------------|
| `API_BASE_URL` | Full URL to the Laravel app (e.g. `http://host.docker.internal:8000`) |
| `CLIENT_KEY` | HMAC client key from `ledger:create-client` |
| `CLIENT_SECRET` | HMAC client secret from `ledger:create-client` |
| `WALLET_ID` | UUID of the user's wallet (asset) account |
| `REVENUE_ID` | UUID of the System Revenue account |

## Expected Output

The test suite produces rich, colorful output with pass/fail badges for each
test phase, culminating in a summary panel showing overall integrity status.

Exit code `0` = all tests passed. Exit code `1` = one or more failures.

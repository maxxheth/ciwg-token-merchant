#!/usr/bin/env python3
"""
═══════════════════════════════════════════════════════════════
  CIWG Token Merchant — Interactive Ledger Integrity Test Suite
═══════════════════════════════════════════════════════════════

A dockerized, interactive test harness that demonstrates
the double-entry, zero-trust, hash-chained AI token ledger.

Environment variables:
    API_BASE_URL   — e.g. http://host.docker.internal:8000
    CLIENT_KEY     — HMAC API client key
    CLIENT_SECRET  — HMAC API client secret
    WALLET_ID      — UUID of the wallet (asset) account to test
    REVENUE_ID     — UUID of the revenue account to test
"""
from __future__ import annotations

import hashlib
import hmac
import json
import os
import sys
import time
from dataclasses import dataclass
from typing import Any

import requests
from rich import box
from rich.console import Console
from rich.live import Live
from rich.panel import Panel
from rich.progress import Progress, SpinnerColumn, TextColumn
from rich.table import Table
from rich.text import Text
from rich.rule import Rule

# ──────────────────────────────────────────────────────────
# Configuration
# ──────────────────────────────────────────────────────────

console = Console()

@dataclass
class Config:
    base_url: str
    client_key: str
    client_secret: str
    wallet_id: str
    revenue_id: str

    @classmethod
    def from_env(cls) -> "Config":
        missing = []
        for var in ("API_BASE_URL", "CLIENT_KEY", "CLIENT_SECRET", "WALLET_ID", "REVENUE_ID"):
            if not os.environ.get(var):
                missing.append(var)
        if missing:
            console.print(f"[bold red]✖ Missing required environment variables:[/] {', '.join(missing)}")
            console.print("\n[dim]Set them via docker run -e or docker-compose environment.[/dim]")
            sys.exit(1)

        return cls(
            base_url=os.environ["API_BASE_URL"].rstrip("/"),
            client_key=os.environ["CLIENT_KEY"],
            client_secret=os.environ["CLIENT_SECRET"],
            wallet_id=os.environ["WALLET_ID"],
            revenue_id=os.environ["REVENUE_ID"],
        )


# ──────────────────────────────────────────────────────────
# HMAC Signing
# ──────────────────────────────────────────────────────────

def sign_request(
    cfg: Config,
    method: str,
    path: str,
    body: str = "",
) -> dict[str, str]:
    """Build HMAC-SHA256 signed headers matching the Laravel middleware."""
    timestamp = str(int(time.time()))
    # Must match middleware: METHOD|/path|timestamp|body
    payload = "|".join([method.upper(), path, timestamp, body])
    signature = hmac.new(
        cfg.client_secret.encode(),
        payload.encode(),
        hashlib.sha256,
    ).hexdigest()
    return {
        "X-Client-Key": cfg.client_key,
        "X-Timestamp": timestamp,
        "X-Signature": signature,
        "Accept": "application/json",
        "Content-Type": "application/json",
    }


def api_get(cfg: Config, path: str) -> requests.Response:
    headers = sign_request(cfg, "GET", path)
    return requests.get(f"{cfg.base_url}{path}", headers=headers, timeout=10)


def api_post(cfg: Config, path: str, data: dict[str, Any]) -> requests.Response:
    body = json.dumps(data)
    headers = sign_request(cfg, "POST", path, body)
    return requests.post(f"{cfg.base_url}{path}", headers=headers, data=body, timeout=10)


# ──────────────────────────────────────────────────────────
# Presentation Helpers
# ──────────────────────────────────────────────────────────

PASS = "[bold green]✔ PASS[/]"
FAIL = "[bold red]✖ FAIL[/]"
WARN = "[bold yellow]⚠ WARN[/]"
INFO = "[bold cyan]ℹ INFO[/]"

step_counter = 0


def step(title: str) -> None:
    global step_counter
    step_counter += 1
    console.print()
    console.print(Rule(f"[bold]Step {step_counter}: {title}[/]", style="cyan"))
    console.print()


def result_badge(ok: bool) -> str:
    return PASS if ok else FAIL


def show_response(resp: requests.Response, label: str = "") -> dict:
    """Pretty-print a response and return its JSON body."""
    ok = resp.ok
    body = {}
    try:
        body = resp.json()
    except Exception:
        pass

    tag = result_badge(ok)
    status_color = "green" if ok else "red"
    header = f"{tag}  {label}  [dim]HTTP {resp.status_code}[/]"
    console.print(header)

    if body:
        table = Table(box=box.SIMPLE_HEAVY, show_header=False, padding=(0, 2))
        table.add_column("Key", style="cyan", no_wrap=True)
        table.add_column("Value")
        for k, v in body.items():
            table.add_row(str(k), str(v))
        console.print(table)
    elif not ok:
        console.print(f"  [dim]{resp.text[:200]}[/]")

    return body


# ──────────────────────────────────────────────────────────
# Test Scenarios
# ──────────────────────────────────────────────────────────

def test_hmac_auth_rejected(cfg: Config) -> bool:
    """Verify the API rejects requests without valid HMAC credentials."""
    step("HMAC Authentication — Reject Invalid Credentials")
    console.print("[dim]Sending request with NO signature headers…[/dim]")

    resp = requests.get(
        f"{cfg.base_url}/api/ledger/integrity",
        headers={"Accept": "application/json"},
        timeout=10,
    )
    ok = resp.status_code == 401
    console.print(f"{result_badge(ok)}  No headers → HTTP {resp.status_code} (expected 401)")

    console.print("[dim]Sending request with WRONG signature…[/dim]")
    headers = {
        "X-Client-Key": cfg.client_key,
        "X-Timestamp": str(int(time.time())),
        "X-Signature": "deadbeef" * 8,
        "Accept": "application/json",
    }
    resp = requests.get(
        f"{cfg.base_url}/api/ledger/integrity",
        headers=headers,
        timeout=10,
    )
    ok2 = resp.status_code == 401
    console.print(f"{result_badge(ok2)}  Wrong signature → HTTP {resp.status_code} (expected 401)")

    console.print("[dim]Sending request with EXPIRED timestamp…[/dim]")
    expired_ts = str(int(time.time()) - 120)
    path = "/api/ledger/integrity"
    payload = "|".join(["GET", path, expired_ts, ""])
    sig = hmac.new(cfg.client_secret.encode(), payload.encode(), hashlib.sha256).hexdigest()
    headers = {
        "X-Client-Key": cfg.client_key,
        "X-Timestamp": expired_ts,
        "X-Signature": sig,
        "Accept": "application/json",
    }
    resp = requests.get(f"{cfg.base_url}{path}", headers=headers, timeout=10)
    ok3 = resp.status_code == 401
    console.print(f"{result_badge(ok3)}  Expired timestamp → HTTP {resp.status_code} (expected 401)")

    return ok and ok2 and ok3


def test_hmac_auth_accepted(cfg: Config) -> bool:
    """Verify the API accepts a correctly signed request."""
    step("HMAC Authentication — Accept Valid Credentials")
    resp = api_get(cfg, "/api/ledger/integrity")
    body = show_response(resp, "Authenticated integrity check")
    return resp.ok


def test_initial_integrity(cfg: Config) -> dict:
    """Check the hash chain is healthy before any mutations."""
    step("Hash Chain Integrity — Baseline")
    resp = api_get(cfg, "/api/ledger/integrity")
    body = show_response(resp, "Chain verification")
    if resp.ok and body.get("status") == "healthy":
        console.print(f"  {INFO}  Chain has {body['total_count']} verified blocks")
    return body


def test_initial_balance(cfg: Config) -> int:
    """Read the wallet balance before mutations."""
    step("Wallet Balance — Baseline")
    resp = api_get(cfg, f"/api/ledger/balance/{cfg.wallet_id}")
    body = show_response(resp, f"Wallet {cfg.wallet_id[:8]}…")
    return body.get("balance", 0)


def test_record_transaction(cfg: Config, amount: int, desc: str) -> dict:
    """Record a token usage transaction (debit revenue, credit wallet)."""
    step(f"Record Transaction — {desc}")
    data = {
        "debit_account_id": cfg.revenue_id,
        "credit_account_id": cfg.wallet_id,
        "amount": amount,
        "description": desc,
    }
    console.print(f"[dim]Posting {amount:,} tokens: {desc}[/dim]")
    resp = api_post(cfg, "/api/ledger/transaction", data)
    body = show_response(resp, "Transaction recorded")
    return body


def test_balance_after(cfg: Config, expected: int) -> bool:
    """Verify wallet balance matches expected value."""
    step("Wallet Balance — Post-Transaction Verification")
    resp = api_get(cfg, f"/api/ledger/balance/{cfg.wallet_id}")
    body = show_response(resp, "Current balance")
    actual = body.get("balance", -1)
    ok = actual == expected
    console.print(f"  {'→':>4}  Expected: {expected:>12,}")
    console.print(f"  {'→':>4}  Actual:   {actual:>12,}")
    console.print(f"  {result_badge(ok)}  Balance {'matches' if ok else 'DOES NOT match'}")
    return ok


def test_chain_still_healthy(cfg: Config, expected_blocks: int | None = None) -> bool:
    """Re-verify chain integrity after mutations."""
    step("Hash Chain Integrity — Post-Transaction")
    resp = api_get(cfg, "/api/ledger/integrity")
    body = show_response(resp, "Chain verification")
    ok = body.get("status") == "healthy"
    if expected_blocks is not None:
        blocks_ok = body.get("total_count") == expected_blocks
        console.print(
            f"  {result_badge(blocks_ok)}  Block count: "
            f"{body.get('total_count')} (expected {expected_blocks})"
        )
        ok = ok and blocks_ok
    return ok


def test_multiple_rapid_transactions(cfg: Config, count: int = 5) -> bool:
    """Fire multiple rapid transactions and verify balance consistency."""
    step(f"Stress Test — {count} Rapid Transactions")

    amount_per = 100
    initial_resp = api_get(cfg, f"/api/ledger/balance/{cfg.wallet_id}")
    initial_balance = initial_resp.json().get("balance", 0)
    console.print(f"  {INFO}  Starting balance: {initial_balance:,}")

    success = 0
    with Progress(
        SpinnerColumn(),
        TextColumn("[progress.description]{task.description}"),
        console=console,
    ) as progress:
        task = progress.add_task("Recording transactions…", total=count)
        for i in range(count):
            data = {
                "debit_account_id": cfg.revenue_id,
                "credit_account_id": cfg.wallet_id,
                "amount": amount_per,
                "description": f"Rapid tx #{i + 1}",
            }
            resp = api_post(cfg, "/api/ledger/transaction", data)
            if resp.ok:
                success += 1
            progress.advance(task)

    console.print(f"  {result_badge(success == count)}  {success}/{count} transactions succeeded")

    # Verify final balance
    expected = initial_balance - (amount_per * success)
    final_resp = api_get(cfg, f"/api/ledger/balance/{cfg.wallet_id}")
    actual = final_resp.json().get("balance", -1)
    balance_ok = actual == expected
    console.print(f"  {result_badge(balance_ok)}  Balance: {actual:,} (expected {expected:,})")

    return success == count and balance_ok


# ──────────────────────────────────────────────────────────
# Summary Reporter
# ──────────────────────────────────────────────────────────

def print_summary(results: dict[str, bool]) -> bool:
    console.print()
    console.print(Rule("[bold]Test Summary[/]", style="magenta"))
    console.print()

    table = Table(box=box.ROUNDED, title="Results", title_style="bold magenta")
    table.add_column("#", justify="right", style="dim", width=4)
    table.add_column("Test", style="white")
    table.add_column("Result", justify="center")

    all_pass = True
    for i, (name, passed) in enumerate(results.items(), 1):
        badge = "[green]PASS[/]" if passed else "[red]FAIL[/]"
        if not passed:
            all_pass = False
        table.add_row(str(i), name, badge)

    console.print(table)
    console.print()

    if all_pass:
        console.print(Panel(
            "[bold green]All tests passed![/]\n\n"
            "The double-entry ledger is operating correctly:\n"
            "• HMAC authentication properly gates the API\n"
            "• Transactions maintain double-entry balance\n"
            "• Hash chain integrity remains uncompromised\n"
            "• Rapid transactions are handled consistently",
            title="✅ LEDGER INTEGRITY VERIFIED",
            border_style="green",
            padding=(1, 3),
        ))
    else:
        failed = [name for name, passed in results.items() if not passed]
        console.print(Panel(
            f"[bold red]{len(failed)} test(s) failed:[/]\n" +
            "\n".join(f"  • {name}" for name in failed),
            title="❌ INTEGRITY CHECK FAILED",
            border_style="red",
            padding=(1, 3),
        ))

    return all_pass


# ──────────────────────────────────────────────────────────
# Main Flow
# ──────────────────────────────────────────────────────────

def main() -> None:
    console.print()
    console.print(Panel(
        "[bold cyan]CIWG Token Merchant[/]\n"
        "[dim]Double-Entry · Zero-Trust · Hash-Chained[/]\n\n"
        "Interactive Ledger Integrity Test Suite\n"
        "[dim]Each step exercises a real API call against the running microservice[/]",
        title="🔐 AI Token Ledger Test Harness",
        border_style="cyan",
        padding=(1, 4),
    ))

    cfg = Config.from_env()
    console.print(f"  {INFO}  Target: [bold]{cfg.base_url}[/]")
    console.print(f"  {INFO}  Client: [bold]{cfg.client_key[:12]}…[/]")
    console.print(f"  {INFO}  Wallet: [bold]{cfg.wallet_id[:12]}…[/]")
    console.print(f"  {INFO}  Revenue: [bold]{cfg.revenue_id[:12]}…[/]")

    results: dict[str, bool] = {}

    # ── Phase 1: Authentication ─────────────────────────
    results["Reject invalid HMAC"] = test_hmac_auth_rejected(cfg)
    results["Accept valid HMAC"] = test_hmac_auth_accepted(cfg)

    # ── Phase 2: Baseline State ──────────────────────────
    chain_before = test_initial_integrity(cfg)
    results["Baseline chain healthy"] = chain_before.get("status") == "healthy"
    blocks_before = chain_before.get("total_count", 0)

    balance_before = test_initial_balance(cfg)
    results["Baseline balance read"] = balance_before >= 0

    # ── Phase 3: Token Usage Transaction ─────────────────
    tx_result = test_record_transaction(cfg, 1_500, "GPT-4o inference: test prompt")
    results["Record transaction"] = "transaction" in tx_result or "message" in tx_result

    expected_balance = balance_before - 1_500
    results["Balance decreased correctly"] = test_balance_after(cfg, expected_balance)

    # ── Phase 4: Post-Transaction Integrity ──────────────
    results["Chain still healthy"] = test_chain_still_healthy(cfg, blocks_before + 1)

    # ── Phase 5: Stress Test ─────────────────────────────
    results["Rapid transactions consistent"] = test_multiple_rapid_transactions(cfg, count=5)

    # ── Phase 6: Final Integrity ─────────────────────────
    final_chain = test_initial_integrity(cfg)
    results["Final chain healthy"] = final_chain.get("status") == "healthy"
    console.print(f"  {INFO}  Total blocks in chain: {final_chain.get('total_count', '?')}")

    # ── Summary ──────────────────────────────────────────
    all_pass = print_summary(results)
    sys.exit(0 if all_pass else 1)


if __name__ == "__main__":
    main()

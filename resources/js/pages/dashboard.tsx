import { Head, useForm, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, DashboardProps } from '@/types';
import { FormEventHandler, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
];

function formatNumber(n: number): string {
    return new Intl.NumberFormat('en-US').format(n);
}

function formatDate(iso: string): string {
    return new Date(iso).toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    });
}

function formatTime(iso: string): string {
    return new Date(iso).toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    });
}

function truncateHash(hash: string): string {
    return `${hash.slice(0, 8)}…${hash.slice(-8)}`;
}

export default function Dashboard({
    walletBalance,
    subscription,
    transactions,
    chainStatus,
}: DashboardProps) {
    const usageForm = useForm({ tokens_to_spend: '' });
    const subscriptionForm = useForm({ type: 'pro' });
    const [selectedPlan, setSelectedPlan] = useState<'basic' | 'pro'>('pro');

    const handleUsageSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        usageForm.post('/ledger', { preserveScroll: true });
    };

    const handleSubscribe: FormEventHandler = (e) => {
        e.preventDefault();
        subscriptionForm.setData('type', selectedPlan);
        subscriptionForm.post('/subscriptions', { preserveScroll: true });
    };

    const handleCancel = () => {
        if (subscription && confirm('Are you sure you want to cancel your subscription?')) {
            router.delete(`/subscriptions/${subscription.id}`, { preserveScroll: true });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                {/* Chain Integrity Banner */}
                <div
                    className={`flex items-center gap-3 rounded-xl border px-4 py-3 text-sm font-medium ${
                        chainStatus.status === 'healthy'
                            ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-400'
                            : 'border-red-500/30 bg-red-500/10 text-red-400'
                    }`}
                >
                    <span className="text-lg">{chainStatus.status === 'healthy' ? '🛡️' : '⚠️'}</span>
                    <span>
                        Ledger Integrity:{' '}
                        <strong className="uppercase">{chainStatus.status}</strong>
                        <span className="ml-2 opacity-70">
                            ({chainStatus.valid_count}/{chainStatus.total_count} blocks verified)
                        </span>
                    </span>
                </div>

                {/* Top Row: Subscription + Wallet */}
                <div className="grid gap-6 md:grid-cols-2">
                    {/* Subscription Card */}
                    <div className="rounded-xl border border-sidebar-border/70 bg-card p-6 dark:border-sidebar-border">
                        <div className="mb-4 flex items-center justify-between">
                            <h2 className="text-lg font-semibold text-foreground">Subscription</h2>
                            {subscription && (
                                <span
                                    className={`rounded-full px-3 py-1 text-xs font-bold uppercase tracking-wider ${
                                        subscription.status === 'active'
                                            ? 'bg-emerald-500/20 text-emerald-400'
                                            : 'bg-amber-500/20 text-amber-400'
                                    }`}
                                >
                                    {subscription.statusLabel}
                                </span>
                            )}
                        </div>

                        {subscription ? (
                            <div className="space-y-3">
                                <div className="flex items-baseline gap-2">
                                    <span className="text-3xl font-bold text-foreground">
                                        {subscription.typeLabel}
                                    </span>
                                    <span className="text-sm text-muted-foreground">Plan</span>
                                </div>
                                <div className="space-y-1 text-sm text-muted-foreground">
                                    <p>Started: {formatDate(subscription.started_at)}</p>
                                    <p>Renews: {formatDate(subscription.ends_at)}</p>
                                </div>
                                <button
                                    onClick={handleCancel}
                                    className="mt-3 rounded-lg border border-red-500/30 px-4 py-2 text-sm font-medium text-red-400 transition-colors hover:bg-red-500/10"
                                >
                                    Cancel Subscription
                                </button>
                            </div>
                        ) : (
                            <form onSubmit={handleSubscribe} className="space-y-4">
                                <p className="text-sm text-muted-foreground">
                                    No active subscription. Choose a plan to get started.
                                </p>
                                <div className="grid grid-cols-2 gap-3">
                                    <button
                                        type="button"
                                        onClick={() => setSelectedPlan('basic')}
                                        className={`rounded-lg border-2 p-4 text-left transition-all ${
                                            selectedPlan === 'basic'
                                                ? 'border-blue-500 bg-blue-500/10'
                                                : 'border-sidebar-border/70 hover:border-blue-500/50 dark:border-sidebar-border'
                                        }`}
                                    >
                                        <div className="text-lg font-bold text-foreground">Basic</div>
                                        <div className="text-sm text-muted-foreground">50,000 tokens</div>
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setSelectedPlan('pro')}
                                        className={`rounded-lg border-2 p-4 text-left transition-all ${
                                            selectedPlan === 'pro'
                                                ? 'border-violet-500 bg-violet-500/10'
                                                : 'border-sidebar-border/70 hover:border-violet-500/50 dark:border-sidebar-border'
                                        }`}
                                    >
                                        <div className="text-lg font-bold text-foreground">Pro</div>
                                        <div className="text-sm text-muted-foreground">500,000 tokens</div>
                                    </button>
                                </div>
                                <button
                                    type="submit"
                                    disabled={subscriptionForm.processing}
                                    className="w-full rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-blue-500 disabled:opacity-50"
                                >
                                    {subscriptionForm.processing
                                        ? 'Activating…'
                                        : `Subscribe to ${selectedPlan === 'basic' ? 'Basic' : 'Pro'}`}
                                </button>
                            </form>
                        )}
                    </div>

                    {/* Wallet Balance Card */}
                    <div className="rounded-xl border border-sidebar-border/70 bg-card p-6 dark:border-sidebar-border">
                        <h2 className="mb-2 text-lg font-semibold text-foreground">AI Token Wallet</h2>
                        <div className="mb-1 flex items-baseline gap-2">
                            <span className="text-5xl font-extrabold tracking-tight text-foreground">
                                {formatNumber(walletBalance)}
                            </span>
                        </div>
                        <p className="mb-6 text-sm text-muted-foreground">Available AI Tokens</p>

                        {/* Simulate Usage Form */}
                        <form onSubmit={handleUsageSubmit} className="space-y-3">
                            <label className="block text-sm font-medium text-foreground">
                                Simulate AI Usage
                            </label>
                            <div className="flex gap-2">
                                <input
                                    type="number"
                                    min="1"
                                    placeholder="Tokens to spend"
                                    value={usageForm.data.tokens_to_spend}
                                    onChange={(e) =>
                                        usageForm.setData('tokens_to_spend', e.target.value)
                                    }
                                    className="flex-1 rounded-lg border border-sidebar-border/70 bg-background px-3 py-2 text-sm text-foreground placeholder:text-muted-foreground focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500 dark:border-sidebar-border"
                                />
                                <button
                                    type="submit"
                                    disabled={usageForm.processing || !usageForm.data.tokens_to_spend}
                                    className="rounded-lg bg-violet-600 px-5 py-2 text-sm font-semibold text-white transition-colors hover:bg-violet-500 disabled:opacity-50"
                                >
                                    {usageForm.processing ? 'Processing…' : 'Run Transaction'}
                                </button>
                            </div>
                            {usageForm.errors.tokens_to_spend && (
                                <p className="text-sm text-red-400">
                                    {usageForm.errors.tokens_to_spend}
                                </p>
                            )}
                        </form>
                    </div>
                </div>

                {/* Transaction History */}
                <div className="rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border">
                    <div className="border-b border-sidebar-border/70 px-6 py-4 dark:border-sidebar-border">
                        <h2 className="text-lg font-semibold text-foreground">Ledger Transaction History</h2>
                    </div>
                    <div className="overflow-x-auto">
                        {transactions.length > 0 ? (
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-sidebar-border/70 text-xs uppercase tracking-wider text-muted-foreground dark:border-sidebar-border">
                                    <tr>
                                        <th className="px-6 py-3 font-medium">Time</th>
                                        <th className="px-6 py-3 font-medium">Description</th>
                                        <th className="px-6 py-3 font-medium text-right">Amount</th>
                                        <th className="px-6 py-3 font-medium">Hash</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-sidebar-border/50 dark:divide-sidebar-border/50">
                                    {transactions.map((tx) => (
                                        <tr
                                            key={tx.id}
                                            className="transition-colors hover:bg-accent/50"
                                        >
                                            <td className="whitespace-nowrap px-6 py-3 text-muted-foreground">
                                                {formatTime(tx.posted_at)}
                                            </td>
                                            <td className="px-6 py-3 text-foreground">
                                                {tx.description}
                                            </td>
                                            <td
                                                className={`whitespace-nowrap px-6 py-3 text-right font-mono font-semibold ${
                                                    tx.amount > 0
                                                        ? 'text-emerald-400'
                                                        : 'text-red-400'
                                                }`}
                                            >
                                                {tx.amount > 0 ? '+' : ''}
                                                {formatNumber(tx.amount)}
                                            </td>
                                            <td className="px-6 py-3 font-mono text-xs text-muted-foreground">
                                                {truncateHash(tx.hash)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        ) : (
                            <div className="px-6 py-12 text-center text-sm text-muted-foreground">
                                No transactions yet. Subscribe to a plan to get started.
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}

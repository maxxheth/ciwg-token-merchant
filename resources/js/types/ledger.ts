export type AccountData = {
    id: string;
    name: string;
    type: string;
    balance: number;
};

export type SubscriptionData = {
    id: string;
    type: string;
    typeLabel: string;
    status: string;
    statusLabel: string;
    started_at: string;
    ends_at: string;
};

export type TransactionRow = {
    id: string;
    description: string;
    amount: number;
    hash: string;
    posted_at: string;
};

export type ChainStatus = {
    status: 'healthy' | 'compromised';
    valid_count: number;
    total_count: number;
    broken_at: string | null;
};

export type DashboardProps = {
    walletBalance: number;
    walletAccountId: string | null;
    subscription: SubscriptionData | null;
    transactions: TransactionRow[];
    chainStatus: ChainStatus;
};

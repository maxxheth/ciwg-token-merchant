<?php

namespace App\Enums;

enum AccountType: string
{
    case Asset = 'asset';
    case Revenue = 'revenue';
    case Liability = 'liability';
    case Expense = 'expense';
}

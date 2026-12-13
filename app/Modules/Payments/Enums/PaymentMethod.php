<?php

namespace App\Modules\Payments\Enums;

use App\Modules\Core\Support\HasLabels;

enum PaymentMethod: string
{
    use HasLabels;

    case Cash = 'cash';
    case InstaPay = 'instapay';
    case VodafoneCash = 'vodafone_cash';
    case Card = 'card';
    case BankTransfer = 'bank_transfer';
    case Cheque = 'cheque';
    case StoreCredit = 'store_credit';

    private const LABELS = [
        'cash' => 'Cash',
        'instapay' => 'InstaPay',
        'vodafone_cash' => 'Vodafone Cash',
        'card' => 'Card',
        'bank_transfer' => 'Bank transfer',
        'cheque' => 'Cheque',
        'store_credit' => 'Store credit',
    ];

    /** Wallet methods and the account-mapping key of the GL account that holds their money. */
    private const WALLET_ACCOUNTS = [
        'instapay' => 'instapay.wallet',
        'vodafone_cash' => 'vodafone_cash.wallet',
    ];

    /** Methods money moves by in a payment form (store credit only ever comes from a return). @return list<self> */
    public static function tender(): array
    {
        return [self::Cash, self::InstaPay, self::VodafoneCash, self::Card, self::BankTransfer, self::Cheque];
    }

    /** Methods money can be paid back to a customer with. @return list<self> */
    public static function refundable(): array
    {
        return [self::Cash, self::InstaPay, self::VodafoneCash, self::Card, self::BankTransfer];
    }

    /** @param  list<self>  $cases  @return list<string> */
    public static function valuesOf(array $cases): array
    {
        return array_map(fn (self $c) => $c->value, $cases);
    }

    /** Mobile wallets (InstaPay, Vodafone Cash): money lands in a wallet account, not the drawer or the bank. */
    public function isWallet(): bool
    {
        return isset(self::WALLET_ACCOUNTS[$this->value]);
    }

    /** Account-mapping key of the wallet's GL account (null for non-wallet methods). */
    public function walletAccountKey(): ?string
    {
        return self::WALLET_ACCOUNTS[$this->value] ?? null;
    }

    /** @return list<string> account-mapping keys of every wallet */
    public static function walletAccountKeys(): array
    {
        return array_values(self::WALLET_ACCOUNTS);
    }
}

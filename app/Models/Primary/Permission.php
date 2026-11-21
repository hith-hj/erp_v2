<?php

declare(strict_types=1);

namespace App\Models\Primary;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class Permission extends Model
{
    use HasUlids;

    /** @var list<string> Permissions supported by tenant operations. */
    public const NAMES = [
        'feedback.*', 'feedback.view', 'feedback.create',
        'documents.sale.*', 'documents.sale.view', 'documents.sale.create', 'documents.sale.update', 'documents.sale.delete',
        'documents.sale.save', 'documents.sale.pay', 'documents.sale.check', 'documents.sale.audit', 'documents.sale.return',
        'documents.sale.refund', 'documents.sale.apply-credit', 'documents.sale.correct', 'documents.sale.export',
        'documents.purchase.*', 'documents.purchase.view', 'documents.purchase.create', 'documents.purchase.update', 'documents.purchase.delete',
        'documents.purchase.save', 'documents.purchase.pay', 'documents.purchase.check', 'documents.purchase.audit', 'documents.purchase.return',
        'documents.purchase.refund', 'documents.purchase.apply-credit', 'documents.purchase.correct', 'documents.purchase.export',
        'partner-finance.*', 'partner-finance.view', 'partner-finance.receive', 'partner-finance.pay', 'partner-finance.reverse',
        'material-reports.*', 'material-reports.view', 'material-reports.export',
        'customer-catalogue.*', 'customer-catalogue.view', 'customer-catalogue.update',
        'users.export',
        'materials.export', 'inventories.export', 'cashiers.export', 'accounts.export',
        'currencies.export', 'units.export', 'partners.export', 'partner-types.export', 'account-types.export', 'expenses.export',
        'accounting.*', 'accounting.view', 'accounting.allocate', 'accounting.pay', 'accounting.receive',
        'accounting.contribute', 'accounting.withdraw', 'accounting.reverse', 'accounting.update-capital', 'accounting.export',
        'ledgers.*', 'ledgers.view', 'ledgers.export',
        'budgets.*', 'budgets.view', 'budgets.create', 'budgets.delete', 'budgets.export',
        'expenses.*', 'expenses.view', 'expenses.create', 'expenses.update', 'expenses.delete',
        'manufacturing.*', 'manufacturing.view', 'manufacturing.create-recipe', 'manufacturing.delete-recipe',
        'manufacturing.create', 'manufacturing.post', 'manufacturing.reverse', 'manufacturing.delete', 'manufacturing.export',
        'documents.*',
        'documents.view',
        'documents.create',
        'documents.update',
        'documents.delete',
        'documents.save',
        'documents.pay',
        'documents.check',
        'documents.audit',
        'documents.return',
        'documents.refund',
        'documents.apply-credit',
        'documents.correct',
        'documents.export',
        'accounts.*',
        'accounts.view',
        'accounts.create',
        'accounts.update',
        'accounts.delete',
        'cashiers.*',
        'cashiers.view',
        'cashiers.create',
        'cashiers.update',
        'cashiers.delete',
        'cashiers.set-default',
        'cash-postings.*',
        'cash-postings.view',
        'cash-postings.deposit',
        'cash-postings.withdrawal',
        'cash-postings.transfer',
        'cash-postings.reverse',
        'inventories.*',
        'inventories.view',
        'inventories.create',
        'inventories.update',
        'inventories.delete',
        'inventories.set-default',
        'inventories.assign',
        'stock.*',
        'stock.view',
        'stock.receipt',
        'stock.withdrawal',
        'stock.transfer',
        'stock.reverse',
        'currencies.*',
        'currencies.view',
        'currencies.create',
        'currencies.update',
        'currencies.delete',
        'currencies.change-rate',
        'currencies.set-default',
        'units.*',
        'units.view',
        'units.create',
        'units.update',
        'units.delete',
        'partners.*',
        'partners.view',
        'partners.create',
        'partners.update',
        'partners.delete',
        'partner-types.*',
        'partner-types.view',
        'partner-types.create',
        'partner-types.update',
        'partner-types.delete',
        'account-types.*',
        'account-types.view',
        'account-types.create',
        'account-types.update',
        'account-types.delete',
        'databases.*',
        'databases.view',
        'databases.create',
        'databases.copy',
        'databases.select',
        'databases.manage-access',
        'settings.*',
        'settings.view',
        'settings.update',
        'materials.*',
        'materials.view',
        'materials.create',
        'materials.update',
        'materials.delete',
    ];

    protected $connection = 'primary';

    protected $fillable = [
        'name',
    ];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(
            Role::class,
            'permission_role',
            'permission_id',
            'role_id'
        );
    }
}

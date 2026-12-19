<?php

use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\BastController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\CoretaxController;
use App\Http\Controllers\ServiceContractController;
use App\Http\Controllers\WarrantyController;
use App\Http\Controllers\DeliveryOrderController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\GoodsReceiptController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StockDebtController;
use App\Http\Controllers\SupplierInvoiceController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\CustomerReturnController;
use App\Http\Controllers\DemoLoanController;
use App\Http\Controllers\InvoicePackController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\StockAdjustmentController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WarehouseController;
use Illuminate\Support\Facades\Route;

Route::get('locale/{locale}', LocaleController::class)->name('locale');

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'show'])->name('login');
    Route::post('login', [LoginController::class, 'login'])->middleware('throttle:login');
    Route::get('two-factor', [TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
    Route::post('two-factor', [TwoFactorController::class, 'verify'])->middleware('throttle:login')->name('two-factor.verify');
    Route::get('forgot-password', [ResetPasswordController::class, 'request'])->name('password.request');
    Route::post('forgot-password', [ResetPasswordController::class, 'email'])->middleware('throttle:password-email')->name('password.email');
    Route::get('reset-password/{token}', [ResetPasswordController::class, 'show'])->name('password.reset');
    Route::post('reset-password', [ResetPasswordController::class, 'reset'])->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::middleware('can:delivery.manage')->group(function () {
        Route::get('returns', [CustomerReturnController::class, 'index'])->name('returns.index');
        Route::get('returns/create', [CustomerReturnController::class, 'create'])->name('returns.create');
        Route::post('returns', [CustomerReturnController::class, 'store'])->name('returns.store');
        Route::get('returns/{return}', [CustomerReturnController::class, 'show'])->name('returns.show');
        Route::get('returns/{return}/print', [CustomerReturnController::class, 'print'])->name('returns.print');
        Route::post('returns/{return}/units/{unit}', [CustomerReturnController::class, 'resolve'])->name('returns.resolve');
    });
    Route::middleware('can:stock.adjust')->group(function () {
        Route::get('stock-adjustments/create', [StockAdjustmentController::class, 'create'])->name('stock-adjustments.create');
        Route::post('stock-adjustments', [StockAdjustmentController::class, 'store'])->name('stock-adjustments.store');
    });
    Route::post('orders/{order}/cancel/decide', [SalesOrderController::class, 'decideCancel'])->middleware('can:approvals.decide')->name('orders.cancel.decide');
    Route::post('stock-adjustments/{adjustment}/decide', [StockAdjustmentController::class, 'decide'])->middleware('can:approvals.decide')->name('stock-adjustments.decide');
    Route::middleware('can:demo.manage')->group(function () {
        Route::get('demo', [DemoLoanController::class, 'index'])->name('demo.index');
        Route::get('demo/create', [DemoLoanController::class, 'create'])->name('demo.create');
        Route::post('demo', [DemoLoanController::class, 'store'])->name('demo.store');
        Route::post('demo/units', [DemoLoanController::class, 'markUnit'])->name('demo.units.mark');
        Route::post('demo/units/{unit}/release', [DemoLoanController::class, 'releaseUnit'])->name('demo.units.release');
        Route::get('demo/{demo}', [DemoLoanController::class, 'show'])->name('demo.show');
        Route::get('demo/{demo}/print', [DemoLoanController::class, 'print'])->name('demo.print');
        Route::post('demo/{demo}/return', [DemoLoanController::class, 'giveBack'])->name('demo.return');
        Route::post('demo/{demo}/extend', [DemoLoanController::class, 'extend'])->name('demo.extend');
    });
    Route::patch('notes/{type}/{id}', [NoteController::class, 'update'])->whereNumber('id')->name('notes.update');
    Route::post('logout', [LoginController::class, 'logout'])->name('logout');
    Route::get('security', [TwoFactorController::class, 'show'])->name('security');
    Route::post('security/enable', [TwoFactorController::class, 'enable'])->middleware('throttle:login')->name('security.enable');
    Route::post('security/disable', [TwoFactorController::class, 'disable'])->middleware('throttle:login')->name('security.disable');
    Route::post('security/recovery-codes', [TwoFactorController::class, 'regenerate'])->name('security.recovery');
    Route::get('password', [PasswordController::class, 'edit'])->name('password.change');
    Route::put('password', [PasswordController::class, 'update'])->name('password.change.update');

    Route::get('/', DashboardController::class)->name('dashboard');

    // Master data
    Route::middleware('can:customers.view')->group(function () {
        Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('customers/create', [CustomerController::class, 'create'])->middleware('can:customers.manage')->name('customers.create');
        Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
    });
    Route::middleware('can:customers.manage')->group(function () {
        Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::get('customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
        Route::put('customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        Route::post('customers/{customer}/merge', [CustomerController::class, 'merge'])->withoutMiddleware('can:customers.manage')->middleware('can:customers.merge')->name('customers.merge');
        Route::post('customers/{customer}/sites', [CustomerController::class, 'storeSite'])->name('customers.sites.store');
        Route::put('customers/{customer}/sites/{site}', [CustomerController::class, 'updateSite'])->name('customers.sites.update');
    });

    Route::middleware('can:suppliers.view')->get('suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
    Route::middleware('can:suppliers.manage')->group(function () {
        Route::get('suppliers/create', [SupplierController::class, 'create'])->name('suppliers.create');
        Route::post('suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::get('suppliers/{supplier}/edit', [SupplierController::class, 'edit'])->name('suppliers.edit');
        Route::put('suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
    });

    Route::middleware('can:products.view')->group(function () {
        Route::get('products', [ProductController::class, 'index'])->name('products.index');
        Route::get('products/lookup', [ProductController::class, 'lookup'])->name('products.lookup');
        Route::get('products/create', [ProductController::class, 'create'])->middleware('can:products.manage')->name('products.create');
        Route::get('products/{product}', [ProductController::class, 'show'])->name('products.show');
    });
    Route::middleware('can:products.manage')->group(function () {
        Route::post('products', [ProductController::class, 'store'])->name('products.store');
        Route::get('products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::post('products/{product}/aliases', [ProductController::class, 'storeAlias'])->name('products.aliases.store');
        Route::delete('products/{product}/aliases/{alias}', [ProductController::class, 'destroyAlias'])->name('products.aliases.destroy');
    });
    Route::middleware('can:brands.manage')->group(function () {
        Route::get('brands', [BrandController::class, 'index'])->name('brands.index');
        Route::post('brands', [BrandController::class, 'store'])->name('brands.store');
        Route::put('brands/{brand}', [BrandController::class, 'update'])->name('brands.update');
    });

    // Purchasing
    Route::middleware('can:imports.manage')->group(function () {
        Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
        Route::post('imports', [ImportController::class, 'store'])->name('imports.store');
        Route::post('imports/unpaid', [ImportController::class, 'unpaid'])->name('imports.unpaid');
        Route::post('imports/stock', [ImportController::class, 'storeStock'])->name('imports.stock');
        Route::get('imports/{batch}', [ImportController::class, 'show'])->name('imports.show');
        Route::delete('imports/{batch}', [ImportController::class, 'destroy'])->name('imports.destroy');
        Route::post('imports/{batch}/confirm', [ImportController::class, 'confirm'])->name('imports.confirm');
        Route::post('imports/{batch}/relink', [ImportController::class, 'relink'])->name('imports.relink');
        Route::post('imports/{batch}/rematch', [ImportController::class, 'rematch'])->name('imports.rematch');
        Route::get('imports/rows/{row}', [ImportController::class, 'row'])->name('imports.row');
        Route::post('imports/rows/{row}/options', [ImportController::class, 'options'])->name('imports.options');
        Route::post('imports/rows/{row}/skip', [ImportController::class, 'skip'])->name('imports.skip');
        Route::post('imports/rows/{row}/undo-project', [ImportController::class, 'undoProject'])->name('imports.undo-project');
        Route::post('imports/rows/{row}/renumber', [ImportController::class, 'renumber'])->name('imports.renumber');
        Route::post('imports/rows/{row}/restore', [ImportController::class, 'restore'])->name('imports.restore');
    });

    Route::middleware('can:purchasing.manage')->group(function () {
        Route::get('purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
        Route::get('purchase-orders/create', [PurchaseOrderController::class, 'create'])->name('purchase-orders.create');
        Route::post('purchase-orders', [PurchaseOrderController::class, 'store'])->name('purchase-orders.store');
        Route::get('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('purchase-orders.show');
        Route::get('purchase-orders/{purchaseOrder}/edit', [PurchaseOrderController::class, 'edit'])->name('purchase-orders.edit');
        Route::put('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'update'])->name('purchase-orders.update');
        Route::post('purchase-orders/{purchaseOrder}/submit', [PurchaseOrderController::class, 'submit'])->name('purchase-orders.submit');
        Route::post('purchase-orders/{purchaseOrder}/sent', [PurchaseOrderController::class, 'markSent'])->name('purchase-orders.sent');
        Route::post('purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchase-orders.cancel');
        Route::put('purchase-orders/{purchaseOrder}/lines/{line}/eta', [PurchaseOrderController::class, 'updateEta'])->name('purchase-orders.eta');
        Route::get('purchase-orders/{purchaseOrder}/print', [PurchaseOrderController::class, 'print'])->name('purchase-orders.print');
        Route::post('purchase-orders/{purchaseOrder}/supplier-invoices', [SupplierInvoiceController::class, 'store'])->name('supplier-invoices.store');
        Route::get('supplier-invoices', [SupplierInvoiceController::class, 'index'])->name('supplier-invoices.index');
        Route::post('supplier-invoices/{supplierInvoice}/payments', [SupplierInvoiceController::class, 'pay'])->name('supplier-invoices.pay');
    });
    // Sales: quotations, customer POs, projects
    Route::middleware('can:quotations.manage')->group(function () {
        Route::get('quotations', [QuotationController::class, 'index'])->name('quotations.index');
        Route::get('quotations/create', [QuotationController::class, 'create'])->name('quotations.create');
        Route::post('quotations', [QuotationController::class, 'store'])->name('quotations.store');
        Route::get('quotations/{quotation}', [QuotationController::class, 'show'])->name('quotations.show');
        Route::get('quotations/{quotation}/edit', [QuotationController::class, 'edit'])->name('quotations.edit');
        Route::put('quotations/{quotation}', [QuotationController::class, 'update'])->name('quotations.update');
        Route::post('quotations/{quotation}/submit', [QuotationController::class, 'submit'])->name('quotations.submit');
        Route::post('quotations/{quotation}/sent', [QuotationController::class, 'markSent'])->name('quotations.sent');
        Route::post('quotations/{quotation}/lost', [QuotationController::class, 'markLost'])->name('quotations.lost');
        Route::post('quotations/{quotation}/revise', [QuotationController::class, 'revise'])->name('quotations.revise');
        Route::get('quotations/{quotation}/print', [QuotationController::class, 'print'])->name('quotations.print');
        Route::get('quotations/{quotation}/excel', [QuotationController::class, 'excel'])->name('quotations.excel');
    });
    Route::middleware('can:orders.manage')->group(function () {
        Route::get('orders', [SalesOrderController::class, 'index'])->name('orders.index');
        Route::get('orders/create', [SalesOrderController::class, 'create'])->name('orders.create');
        Route::post('orders', [SalesOrderController::class, 'store'])->name('orders.store');
        Route::post('orders/{order}/files', [SalesOrderController::class, 'upload'])->name('orders.upload');
        Route::post('orders/{order}/cancel', [SalesOrderController::class, 'cancel'])->name('orders.cancel');
    });
    Route::get('orders/{order}', [SalesOrderController::class, 'show'])->name('orders.show');
    Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::put('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::get('files/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');

    // Delivery, billing, BAST
    Route::middleware('can:delivery.manage')->group(function () {
        Route::get('delivery', [DeliveryOrderController::class, 'index'])->name('delivery.index');
        Route::get('delivery/create', [DeliveryOrderController::class, 'create'])->name('delivery.create');
        Route::post('delivery', [DeliveryOrderController::class, 'store'])->name('delivery.store');
        Route::get('delivery/{delivery}', [DeliveryOrderController::class, 'show'])->name('delivery.show');
        Route::get('delivery/{delivery}/print', [DeliveryOrderController::class, 'print'])->name('delivery.print');
        Route::post('delivery/{delivery}/sign', [DeliveryOrderController::class, 'sign'])->name('delivery.sign');
        Route::post('delivery/{delivery}/surat-jalan', [DeliveryOrderController::class, 'suratJalan'])->name('delivery.sj.store');
        Route::get('delivery/{delivery}/surat-jalan', [DeliveryOrderController::class, 'printSuratJalan'])->name('delivery.sj');
        Route::post('delivery/{delivery}/cancel', [DeliveryOrderController::class, 'cancel'])->name('delivery.cancel');
    });
    Route::middleware('can:invoices.manage')->group(function () {
        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::get('invoices/{invoice}/print', [InvoiceController::class, 'print'])->name('invoices.print');
        Route::get('invoices/{invoice}/pack', [InvoicePackController::class, 'show'])->name('invoices.pack');
        Route::get('invoices/{invoice}/pack/print', [InvoicePackController::class, 'print'])->name('invoices.pack.print');
        Route::post('invoices/{invoice}/files', [InvoicePackController::class, 'upload'])->name('invoices.files');
        Route::post('orders/{order}/proforma', [InvoiceController::class, 'proforma'])->name('invoices.proforma');
        Route::post('orders/{order}/invoice', [InvoiceController::class, 'store'])->name('invoices.store');
        Route::post('invoices/{invoice}/convert', [InvoiceController::class, 'convert'])->name('invoices.convert');
        Route::put('invoices/{invoice}/faktur', [InvoiceController::class, 'faktur'])->name('invoices.faktur');
        Route::put('invoices/{invoice}/withholdings/{withholding}', [InvoiceController::class, 'withholding'])->name('invoices.withholding');
        Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
    });
    Route::middleware('can:payments.manage')->group(function () {
        Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::get('payments/create', [PaymentController::class, 'create'])->name('payments.create');
        Route::post('payments', [PaymentController::class, 'store'])->name('payments.store');
    });
    Route::get('projects/{project}/bast/create', [BastController::class, 'create'])->name('bast.create');
    Route::post('projects/{project}/bast', [BastController::class, 'store'])->name('bast.store');
    Route::get('bast/{bast}', [BastController::class, 'show'])->name('bast.show');
    Route::get('bast/{bast}/print', [BastController::class, 'print'])->name('bast.print');
    Route::post('bast/{bast}/sign', [BastController::class, 'sign'])->name('bast.sign');

    Route::get('warranty', [WarrantyController::class, 'index'])->middleware('can:customers.view')->name('warranty.index');
    Route::middleware('can:service.manage')->group(function () {
        Route::get('service', [ServiceContractController::class, 'index'])->name('service.index');
        Route::get('service/create', [ServiceContractController::class, 'create'])->name('service.create');
        Route::post('service', [ServiceContractController::class, 'store'])->name('service.store');
        Route::get('service/{service}', [ServiceContractController::class, 'show'])->name('service.show');
        Route::put('service/{service}/visits/{visit}', [ServiceContractController::class, 'visit'])->name('service.visit');
    });

    Route::middleware('can:faktur.export')->group(function () {
        Route::get('coretax', [CoretaxController::class, 'index'])->name('coretax.index');
        Route::post('coretax/download', [CoretaxController::class, 'download'])->name('coretax.download');
    });

    Route::get('export/{type}', ExportController::class)->name('export');

    Route::middleware('can:approvals.decide')->group(function () {
        Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals.index');
        Route::post('quotations/{quotation}/approve', [QuotationController::class, 'approve'])->name('quotations.approve');
        Route::post('quotations/{quotation}/reject', [QuotationController::class, 'reject'])->name('quotations.reject');
        Route::post('delivery/{delivery}/approve', [DeliveryOrderController::class, 'approve'])->name('delivery.approve');
        Route::post('delivery/{delivery}/reject', [DeliveryOrderController::class, 'reject'])->name('delivery.reject');
        Route::post('purchase-orders/{purchaseOrder}/approve', [PurchaseOrderController::class, 'approve'])->name('purchase-orders.approve');
        Route::post('purchase-orders/{purchaseOrder}/reject', [PurchaseOrderController::class, 'reject'])->name('purchase-orders.reject');
    });

    // Warehouse
    Route::middleware('can:stock.receive')->group(function () {
        Route::get('receiving', [GoodsReceiptController::class, 'index'])->name('receiving.index');
        Route::get('receiving/{purchaseOrder}', [GoodsReceiptController::class, 'create'])->name('receiving.create');
        Route::post('receiving/{purchaseOrder}', [GoodsReceiptController::class, 'store'])->name('receiving.store');
    });
    Route::middleware('can:stock.browse')->group(function () {
        Route::get('stock', [StockController::class, 'index'])->name('stock.index');
        Route::get('stock/incoming', [StockController::class, 'incoming'])->name('stock.incoming');
        Route::get('stock/serial', [StockController::class, 'serial'])->name('stock.serial');
        Route::post('stock/debts', [StockDebtController::class, 'store'])->name('stock-debts.store');
        Route::put('stock/debts/{debt}', [StockDebtController::class, 'update'])->name('stock-debts.update');
        Route::post('stock/debts/{debt}/settle', [StockDebtController::class, 'settle'])->name('stock-debts.settle');
        Route::get('stock/adjustments', [StockAdjustmentController::class, 'index'])->name('stock-adjustments.index');
        Route::get('stock/adjustments/{adjustment}', [StockAdjustmentController::class, 'show'])->whereNumber('adjustment')->name('stock-adjustments.show');
        Route::get('stock/{product}', [StockController::class, 'show'])->name('stock.show');
    });

    // Administration (superuser)
    Route::middleware('can:users.manage')->group(function () {
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::get('users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
        Route::post('users/{user}/reset-two-factor', [TwoFactorController::class, 'reset'])->name('users.reset-2fa');
        Route::post('users/{user}/unlock', [UserController::class, 'unlock'])->name('users.unlock');
    });
    Route::middleware('can:warehouses.manage')->group(function () {
        Route::get('warehouses', [WarehouseController::class, 'index'])->name('warehouses.index');
        Route::post('warehouses', [WarehouseController::class, 'store'])->name('warehouses.store');
        Route::put('warehouses/{warehouse}', [WarehouseController::class, 'update'])->name('warehouses.update');
    });
    Route::middleware('can:settings.manage')->group(function () {
        Route::get('settings', [SettingController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingController::class, 'update'])->name('settings.update');
    });
    Route::middleware('can:audit.view')->get('audit-log', [AuditLogController::class, 'index'])->name('audit.index');
});

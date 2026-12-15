<?php

namespace Modules\Ecommerce\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Services\EcommerceOrderInvoicePresenter;

/**
 * @group Ecommerce-Customer-Invoice
 *
 * The customer's invoice as a web page, reached only through the short-lived signed link the orders API hands out
 * (`GET /orders/{id}/invoice-link`): the browser prints it or saves it as PDF. One section per delivered package.
 */
class CustomerInvoiceController extends Controller
{
    public function show(string $order, EcommerceOrderInvoicePresenter $invoices)
    {
        $model = EcommerceOrder::query()->findOrFail($order);
        $data = $invoices->build($model, EcommerceOrderInvoicePresenter::CUSTOMER);
        abort_if($data === null, 404, 'An invoice is available once a package has been delivered.');
        [$logo, $invoice] = $invoices->branding();

        return view('ecommerce::invoices.order', compact('data', 'logo', 'invoice'));
    }
}

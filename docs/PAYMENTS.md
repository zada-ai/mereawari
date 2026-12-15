# Payments: server-side verification

A payment is credited (wallet top-up, ride, subscription, food order) **only after the server has asked the
payment provider whether it was really paid**. Nothing the browser or a webhook body says is trusted:
return-URL parameters, `transaction_id`, `status` fields and `amount` fields can all be forged.

## How it works

1. The customer opens a payment page (`/stripe`, `/razorpay`, ...). The server creates a pending row in
   `payments` and a provider checkout (Stripe session, Razorpay order, PayPal order, ...). It **stores the
   provider's checkout id** on the row (`gateway_order_id`).
2. After paying, the browser comes back to the success URL. The server calls the provider **server to server**
   with its secret key (`app/Services/Payments/Verifiers/*Verifier.php`) and requires that the payment
   - belongs to *this* pending payment (id / reference / order stored in step 1),
   - is in a paid state,
   - is for at least the amount due and in the same currency.
3. Only then `settleVerifiedPayment()` credits the account. It runs under a database row lock, so a browser
   return and a webhook arriving together credit **once**; repeating a callback is harmless; and one provider
   payment id can never settle two payments (`payments.gateway + gateway_reference` is unique).

A callback that the provider does not confirm credits nothing and shows the failure page.

## Verification used per gateway

| Gateway | Checked with the provider |
|---|---|
| Stripe | Checkout Session retrieved: `payment_status = paid`, created for this payment (`client_reference_id`), amount/currency |
| Razorpay | Order fetched: `status = paid`, receipt `order_<payment id>`, `amount_paid`, currency |
| Paystack | `/transaction/verify/{reference}`: `success`, reference starts with the payment id, amount, currency |
| Flutterwave | `/transactions/verify_by_reference`: `successful`, `tx_ref` starts with the payment id, amount, currency |
| Khalti | `/api/v2/payment/verify/` for the token and exact amount; `product_identity` = payment id |
| Mercado Pago | `/v1/payments/search` by the stored `external_reference`: `approved`, amount, currency |
| OpenPix | Charge read back by `correlationID` (= payment id): `COMPLETED`, value |
| PayPal | Order id returned must be the one stored at creation; capture `COMPLETED`, amount, currency |
| Cashfree | `/pg/orders/order_<payment id>`: `PAID`, amount, currency |
| Paymongo | Checkout session stored at creation: a `paid` payment, amount, currency |
| FedaPay | Transaction retrieved: `approved`, description = this payment, amount, currency |
| FlexPay | `/check/{orderNumber}` stored at creation: status `0`, reference `TXN_<payment id>`, amount |
| MyFatoorah | `GetPaymentStatus` by the stored InvoiceId: `Paid`, amount |
| SSLCommerz | Validation API: `VALID`, `tran_id` = this payment, amount/currency **from SSLCommerz** (not from the request) |
| Xendit | Invoice stored at creation: `PAID`/`SETTLED`, `external_id` = this payment, amount |
| PawaPay | Deposit read back: `COMPLETED`, amount, currency |

Mobile-app card payments (Stripe) are charged by the server itself and confirmed by a Stripe-signed webhook.

## New admin settings

Flutterwave and Khalti checkout widgets only use a *public* key. Verification needs the *secret* key, so there
are four new fields in **Payment Gateways**:

- Flutterwave: *Test Server Secret Key* / *Live Server Secret Key* (`FLWSECK...`)
- Khalti: *Test Server Secret Key* / *Live Server Secret Key*

If they are empty those two gateways **refuse to credit** (fail closed). Optional `.env` overrides:
`FLUTTERWAVE_SECRET_KEY`, `KHALTI_SECRET_KEY`. Run `php artisan migrate` to create the new columns/settings.

## Webhook URLs to register in the provider dashboards

| Provider | URL | Notes |
|---|---|---|
| Mercado Pago | `https://YOUR-DOMAIN/webhook/mercadopago` | The body is only a pointer; the payment is re-read from Mercado Pago |
| OpenPix | `https://YOUR-DOMAIN/api/v1/open-pix/callback` | Same: the charge is re-read from OpenPix |
| PawaPay | `https://YOUR-DOMAIN/pawapay/webhook` | If a webhook secret is set, the `x-pawapay-signature` header is **required** |
| SSLCommerz | `https://YOUR-DOMAIN/sslcommerz/payment/ipn` | Amount in the IPN is ignored; read from SSLCommerz |
| Stripe (mobile app cards) | `https://YOUR-DOMAIN/api/v1/payment/stripe/listen-webhooks` | Signed; set the webhook secret |

## Testing a gateway

Use the provider's **test mode** keys. A real test payment must credit once; opening the success URL with a
made-up `transaction_id`, or reloading it, must credit nothing extra. Failures are logged in
`storage/logs/laravel.log` as `payment_verification_failed` / `payment_not_settled`.

## Known limits

- Razorpay, Paystack, Flutterwave, Khalti, PayPal and the other redirect gateways settle when the customer's
  browser returns. If the customer closes the browser before returning, the payment stays pending until they
  open the success URL again (provider-side webhooks for these are not wired yet).
- The `Orange`, `Bankily` and `Braintree` API controllers are not used by the app's routes and were not changed.

export const cancellationPolicyHelpContent = {
  adminCancellationPolicies: {
    title: 'How food cancellation policies work',
    summary:
      'This page controls when customers, restaurants, and drivers can cancel a food order, how much fee is charged, and who gets compensated. The app picks the matching stage rule at cancel time and shows the fee to the customer before they confirm.',
    bullets: [
      'Stage = current order status (and “driver arrived at restaurant” when the driver has arrived)',
      'Customer fee usually grows as the order progresses (preparing → ready → driver assigned)',
      'Restaurant / driver / auto cancels normally refund the customer in full (fee rules with actor store/driver/auto)',
      'Save Policy for timers & compensation; Save on each fee-rule or reason row separately',
    ],
    steps: [
      {
        heading: 'Order journey (stages)',
        body: 'Orders move through: pending_payment → placed → store_accepted → preparing → ready_for_pickup → driver_assigned → (driver_arrived_restaurant) → picked_up → delivered. Fee rules are keyed by this stage plus who cancelled (user, store, driver, auto, admin).',
      },
      {
        heading: 'Free cancel window',
        body: 'Right after the order is placed, customers can cancel free for this many seconds (default ~90). Use this so accidental orders are easy to undo.',
      },
      {
        heading: 'Soft window after accept',
        body: 'After the restaurant accepts, a short soft window can still treat the cancel as free or lower-fee before kitchen work is assumed. After it ends, the store_accepted fee rule applies.',
      },
      {
        heading: 'Accept timeout',
        body: 'If the restaurant does not accept within these minutes, the system auto-cancels the order and the customer gets a full refund (auto rules).',
      },
      {
        heading: 'Allow cancel until pickup',
        body: 'When ON, customers may cancel (with higher fees) until the driver picks up food. When OFF, cancel stops earlier (typically after store_accepted / preparing depending on your rules). After pickup, customer cancel is blocked either way.',
      },
      {
        heading: 'Driver compensation',
        body: 'If a customer (or sometimes store/admin) cancels after a driver is already assigned or has arrived at the restaurant, the driver can be credited this amount to their wallet for the wasted trip.',
      },
      {
        heading: 'Failed delivery (after pickup)',
        body: 'Drivers use Unable to deliver after a contact wait (default 6 minutes). The order becomes failed_delivery: prepaid customers get item refund minus delivery fee; COD creates a wallet due for delivery; the driver is credited the delivery share.',
      },
      {
        heading: 'Stage fee rules table',
        body: 'Each row = one stage + who cancelled. Type “percent” means % of chargeable food amount (items − discounts). “fixed” is a flat amount. “Delivery refund %” controls how much of the delivery fee is returned (0 = keep delivery fee when a driver was already involved). Turn Active off to ignore a row.',
      },
      {
        heading: 'Example',
        body: 'Customer cancels while preparing with percent=25 and delivery refund=100 → customer pays ~25% of food value as fee, gets the rest of food + full delivery back (if unpaid delivery wasn’t already spent). Same customer cancel at driver_assigned with delivery refund=0 → higher food fee and delivery usually not refunded (driver compensation may apply).',
      },
      {
        heading: 'Cancellation reasons',
        body: 'These labels appear in the customer / store / driver cancel UI. “Note?” forces an extra text note. Inactive reasons are hidden from apps. Sort controls display order.',
      },
      {
        heading: 'Refunds after cancel',
        body: 'Wallet payments refund instantly. Online (card/UPI) creates a row in Food Delivery → Refund requests for admin to process in the gateway. COD cancellation fees are debited from the customer wallet when possible; otherwise they become a wallet due and cash on delivery stays blocked until cleared.',
      },
      {
        heading: 'Related settings',
        body: 'Food Delivery → Settings also has free-window, soft-window, and driver-comp fields. Saving Settings syncs those values into this default policy. Prefer editing timers here or in Settings — keep them consistent.',
      },
    ],
  },
};

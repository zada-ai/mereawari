export const payoutHelpContent = {
  adminPayoutMethods: {
    title: 'How store payout methods work',
    summary: 'Define the payout method types and fields each branch must fill in before they can receive scheduled payouts.',
    bullets: [
      'Create methods such as bank transfer or UPI with custom fields',
      'Mark fields as required so branches cannot receive payouts until complete',
      'When multiple methods are active, the store owner picks one preferred method per branch',
    ],
    steps: [
      {
        heading: 'Create payout methods',
        body: 'Add a method name (e.g. bank_transfer, upi) and one or more fields (account number, IFSC, UPI ID, etc.). Set field type and whether each field is required.',
      },
      {
        heading: 'Activate methods',
        body: 'Only active methods appear in the store portal. You can disable a method without deleting it if you want to stop new sign-ups while keeping existing data.',
      },
      {
        heading: 'Store owner setup',
        body: 'Each branch selects a preferred method on Profile → Payout details and fills in the required fields. Payout batches are only created for branches with a complete payout profile.',
      },
      {
        heading: 'What stores receive',
        body: 'Store net earnings per order = subtotal − admin commission − promo discount − offer discount. Delivery fees, service tax, and convenience fees are not included in the store payout amount.',
      },
    ],
  },

  adminPayouts: {
    title: 'How store payout batches work',
    summary: 'Review pending balances, create payout batches per branch, transfer funds manually, then mark batches as paid with a bank reference.',
    bullets: [
      'Batches group eligible delivered orders for one branch',
      'Payout destination is snapshotted when the batch is created',
      'Scheduled batches run daily or weekly based on Food Delivery Settings',
    ],
    steps: [
      {
        heading: 'When orders become payable',
        body: 'After an app order is delivered (or rated), settlement is finalized. Store net = subtotal − commission − promo/offer discounts. POS orders and undelivered orders are excluded.',
      },
      {
        heading: 'Minimum threshold',
        body: 'A batch is created only when the branch pending balance meets the minimum payout amount configured under Food Delivery → Settings. Branches without valid payout details are skipped.',
      },
      {
        heading: 'Create a batch',
        body: 'Select a branch and click Create batch, or wait for the scheduled job (daily/weekly). The batch locks the payout method and field values at creation time for your records.',
      },
      {
        heading: 'Mark as paid',
        body: 'Transfer funds to the store using the snapshot details, then open the batch and enter the bank UTR or transfer reference. Orders in the batch are marked as paid out.',
      },
      {
        heading: 'COD orders',
        body: 'For cash-on-delivery orders the driver collects payment from the customer. The platform still pays the store their net food earnings on the payout schedule separately.',
      },
    ],
  },

  storeReports: {
    title: 'How your payouts work',
    summary: 'Pending payout is what you have earned but not yet received. Paid out is what has already been transferred to your account.',
    bullets: [
      'Only delivered app orders count — POS orders are excluded',
      'Net earnings = food subtotal − commission − promo/offer discounts',
      'Delivery fees go to the platform and driver, not to your branch',
    ],
    steps: [
      {
        heading: 'What you earn',
        body: 'When a customer order is delivered, your net amount is calculated: food subtotal minus admin commission and any promo or offer discounts applied to that order.',
      },
      {
        heading: 'Pending vs paid',
        body: 'Pending payout shows orders that are settled but not yet included in a paid batch. Paid out shows orders already transferred by the platform.',
      },
      {
        heading: 'Minimum and schedule',
        body: 'Payouts are sent when your pending balance reaches the platform minimum (shown on this page). Batches may be created daily, weekly, or manually by admin depending on platform settings.',
      },
      {
        heading: 'Payout details required',
        body: 'Add your payout method and required fields on Profile → Payout details. Without this, batches cannot be created for your branch.',
      },
      {
        heading: 'Cash on delivery',
        body: 'For COD orders the delivery partner collects cash from the customer. Your net food earnings are still paid to you separately on the regular payout schedule.',
      },
    ],
  },

  storeProfile: {
    title: 'How to set up payout details',
    summary: 'Save your preferred payout method and required account fields so the platform can transfer your branch earnings.',
    bullets: [
      'One preferred payout method per branch',
      'All required fields must be filled before payouts can start',
      'You can switch methods if admin enables more than one',
    ],
    steps: [
      {
        heading: 'Choose a method',
        body: 'If only one payout method is available it is selected automatically. If several are active, pick the one you want to receive transfers on (e.g. bank transfer vs UPI).',
      },
      {
        heading: 'Fill required fields',
        body: 'Enter the details for your chosen method — account holder name, account number, IFSC, UPI ID, or whatever fields admin configured. Required fields are marked with *.',
      },
      {
        heading: 'Save payout details',
        body: 'Click Save payout details. This is separate from Save profile above. Your branch must have complete payout info before any payout batch can be created.',
      },
      {
        heading: 'Track earnings',
        body: 'View pending balance, payout history, and minimum threshold on Reports & Earnings after your orders are delivered.',
      },
    ],
  },
};

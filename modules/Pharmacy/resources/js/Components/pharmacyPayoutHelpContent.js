export const payoutHelpContent = {
  adminPayouts: {
    title: 'How store payout batches work',
    summary: 'Review pending balances, create payout batches per branch, transfer funds manually, then mark batches as paid with a bank reference.',
    bullets: [
      'Batches group eligible delivered orders for one branch',
      'Payout destination is snapshotted when the batch is created',
      'Scheduled batches run daily or weekly based on Pharmacy Settings',
    ],
    steps: [
      {
        heading: 'When orders become payable',
        body: 'After an app order is delivered (or rated), settlement is finalized. Store net = subtotal − commission − promo discount. POS orders and undelivered orders are excluded.',
      },
      {
        heading: 'Minimum threshold',
        body: 'A batch is created only when the branch pending balance meets the minimum payout amount configured under Pharmacy → Settings. Branches without valid payout details are skipped.',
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
        body: 'For cash-on-delivery orders the driver collects payment from the customer. The platform still pays the store their net pharmacy earnings on the payout schedule separately.',
      },
    ],
  },

  storeReports: {
    title: 'How your payouts work',
    summary: 'Pending payout is what you have earned but not yet received. Paid out is what has already been transferred to your account.',
    bullets: [
      'Only delivered app orders count — POS orders are excluded',
      'Net earnings = pharmacy subtotal − commission − promo discount',
      'Delivery fees go to the platform and driver, not to your branch',
    ],
    steps: [
      {
        heading: 'What you earn',
        body: 'When a customer order is delivered, your net amount is calculated: pharmacy subtotal minus admin commission and any promo discount applied to that order.',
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
        body: 'Add your payout method and required fields on the Payout page. Without this, batches cannot be created for your branch.',
      },
      {
        heading: 'Cash on delivery',
        body: 'For COD orders the delivery partner collects cash from the customer. Your net pharmacy earnings are still paid to you separately on the regular payout schedule.',
      },
    ],
  },

  storePayout: {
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
        body: 'Click Save. Your branch must have complete payout info before any payout batch can be created.',
      },
      {
        heading: 'Track earnings',
        body: 'View pending balance, payout history, and minimum threshold on Reports after your orders are delivered.',
      },
    ],
  },
};

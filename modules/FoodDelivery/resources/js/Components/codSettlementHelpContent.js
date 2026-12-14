export const codSettlementHelpContent = {
  title: 'How COD cash settlement works',
  summary:
    'When a driver collects Cash on Delivery, they keep their delivery earnings and owe the rest to the platform. This page tracks that outstanding cash and lets you verify remittances.',
  bullets: [
    'Driver collects full order total from the customer in cash',
    'Net remittance due = order total − driver delivery share',
    'Platform still pays the restaurant via store payouts; remitted COD funds cover that float',
    'Drivers with outstanding above the limit can be blocked from new COD jobs',
  ],
  steps: [
    {
      heading: '1. Customer pays COD',
      body: 'At checkout the order uses Cash on Delivery. The customer pays the full order total (food + delivery fee + fees) in cash when the driver delivers.',
    },
    {
      heading: '2. Ledger posts on delivery',
      body: 'When the trip is completed, the system records cash collected and the remittance due. Remittance = total_price − delivery_fee_driver_amount. The driver keeps the delivery share in cash; everything else is owed to admin.',
    },
    {
      heading: '3. Outstanding balance grows',
      body: 'Each COD delivery adds to the driver’s outstanding amount. KPIs on this page show fleet-wide pending cash, lifetime collected, drivers with balance, and open settlement requests.',
    },
    {
      heading: '4. Driver or admin settles',
      body: 'Drivers can submit a settlement request from the app (UPI, bank transfer, cash at office, or wallet). Admins can also Mark paid / Partial / Wallet offset directly from a driver’s ledger drawer.',
    },
    {
      heading: '5. Verify settlement requests',
      body: 'Open the Settlement queue tab for pending requests. Approve after confirming payment (UTR, cash receipt, etc.) or Reject with a reason. Approval reduces outstanding and records remitted amounts.',
    },
    {
      heading: '6. Adjustments & wallet offset',
      body: 'Use Manual adjustment for disputes, write-offs, or corrections (increase or decrease payable). Wallet offset debits the driver’s digital wallet and clears the same amount from COD outstanding.',
    },
    {
      heading: '7. COD block & float',
      body: 'If outstanding reaches the configured limit (Food Delivery → Settings → Payouts), the driver is blocked from accepting new COD food orders until they settle. “COD store payout float” is restaurant net on COD orders not yet paid out—money the platform advances while cash still sits with drivers.',
    },
    {
      heading: 'What you should do daily',
      body: 'Review Drivers with outstanding or Overdue filters, clear the Settlement queue, and chase blocked / high-balance drivers. Export CSV for finance reconciliation. Confirm Settings has COD cash ledger enabled and the outstanding limit set correctly.',
    },
  ],
};

export const refundHelpContent = {
  adminRefundRequests: {
    title: 'How food refund requests work',
    summary: 'This queue is for online (card/UPI) orders that were cancelled after payment. You must refund the customer through your payment gateway, then mark the request here.',
    bullets: [
      'Wallet-paid orders are refunded automatically — they do not appear here',
      'Refund amount = order total minus any cancellation fee',
      'Cancellation fees apply when the customer cancels (configured in Food Delivery → Settings)',
      'Approve only after the gateway refund has actually been sent to the customer',
    ],
    steps: [
      {
        heading: 'When a request is created',
        body: 'After a paid online food order is cancelled (by customer, restaurant, or auto-timeout), the system calculates the refund. If the amount is greater than zero and payment was online, a row is added here with status Requested.',
      },
      {
        heading: 'Refund amount',
        body: 'Original amount is what the customer paid. Cancellation fee is deducted when the customer cancels (fixed or percentage from Food Delivery settings). Refund is the net amount you should return via the gateway.',
      },
      {
        heading: 'Wallet orders',
        body: 'Orders paid from the in-app wallet are credited back to the customer wallet immediately on cancellation. No admin action is required and those orders will not show in this list.',
      },
      {
        heading: 'Cash on delivery',
        body: 'COD orders are settled in cash at delivery. They do not create gateway refund requests in this queue.',
      },
      {
        heading: 'Approve',
        body: 'Open your payment provider dashboard (e.g. Razorpay, Stripe), issue a refund for the Refund amount shown, then click Approve here to mark the order as refunded in the platform.',
      },
      {
        heading: 'Decline',
        body: 'Use Decline if the refund should not be processed (e.g. policy exception already handled offline). The order refund status is updated to declined.',
      },
      {
        heading: 'Store visibility',
        body: 'Restaurant owners can view refund history for their branch under Store portal → Refunds (read-only). Only platform admin can approve or decline gateway refunds.',
      },
    ],
  },
};

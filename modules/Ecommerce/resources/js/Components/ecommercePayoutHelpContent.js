export const payoutHelpContent = {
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
        heading: 'When you get paid',
        body: 'Once orders exist, each sub-order is paid out after delivery plus the hold period set by the platform, and never while a return on it is open.',
      },
    ],
  },
};

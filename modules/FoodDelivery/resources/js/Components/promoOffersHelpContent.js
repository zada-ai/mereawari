export const promoOffersHelpContent = {
  adminPromos: {
    title: 'How promo codes work',
    summary: 'Create discount codes customers apply at checkout — platform-wide or limited to one restaurant.',
    bullets: [
      'Leave Restaurant empty for a global code valid at any store; pick a store to limit it',
      'Customers enter the code in the app cart/checkout — it is not applied automatically',
      'Promo discounts reduce the restaurant’s net earnings (same as store-created codes)',
      'Store offers advertise a branch promo on the restaurant page; restaurants link offers to a promo in the portal',
    ],
    steps: [
      {
        heading: 'Create a code',
        body: 'Choose percentage or flat discount, optional min order, max discount (for %), total and per-user usage limits, and an optional start/end schedule. Toggle Active when the code should go live.',
      },
      {
        heading: 'Global vs restaurant',
        body: 'A global promo (no restaurant) can be used at any eligible store. A store-scoped promo only works when the cart is at that restaurant. Stores can also create their own codes for their branch only.',
      },
      {
        heading: 'Order-wide vs items only',
        body: 'Order-wide applies the discount to the eligible cart subtotal. Items only calculates the discount from matching line items. Optionally restrict to specific menu items or categories — the cart must include at least one match.',
      },
      {
        heading: 'Usage and schedule',
        body: 'Total uses and per-user limits are enforced at checkout. Outside the start/end window (or when inactive) the code is rejected. The list shows how many times each code has been redeemed.',
      },
      {
        heading: 'Promos vs store offers',
        body: 'Only promo codes change the order total at checkout. Store offers must link to a branch promo; they show “Use code …” on the restaurant page but do not auto-apply the discount.',
      },
    ],
  },

  storePromos: {
    title: 'How your promo codes work',
    summary: 'Create discount codes for your restaurant that customers enter at checkout.',
    bullets: [
      'Codes you create apply only to this branch',
      'Customers must enter the code in the app — they are not applied automatically',
      'Promo discounts come out of your net payout (food subtotal − commission − discounts)',
      'To advertise a code on your restaurant page, create an Offer and link this promo',
    ],
    steps: [
      {
        heading: 'Create a code',
        body: 'Set percentage or flat discount, optional min order value, max discount (percentage codes), total and per-customer usage limits, and an optional schedule. Keep Active on for customers to redeem it.',
      },
      {
        heading: 'Order-wide vs items only',
        body: 'Order-wide discounts the eligible cart subtotal. Items only discounts matching item lines. You can limit the code to selected menu items or categories; the cart needs at least one of those items.',
      },
      {
        heading: 'Checkout',
        body: 'Eligible codes for this restaurant appear in the customer app. If the cart is below the min order, the code is used up, or items do not match, the customer sees why it cannot be applied.',
      },
      {
        heading: 'Usage and payout',
        body: 'Track redemptions from the list and usage modal. When an order completes, the promo discount reduces your store net amount on reports and payouts.',
      },
      {
        heading: 'Promos vs offers',
        body: 'Create the promo first. Under Offers, pick that promo so customers see “Use code …” on your restaurant page. The discount still only applies when they enter the code at checkout.',
      },
    ],
  },

  storeOffers: {
    title: 'How store offers work',
    summary: 'An offer advertises a promo code on your restaurant page — you must link an existing promo first.',
    bullets: [
      'Create a promo code under Promo Codes, then select it when creating the offer',
      'Discount terms always come from the linked promo',
      'Customers see the code on the offer card and must apply it at checkout',
      'Offers with no linked promo (or an inactive/expired promo) are not shown to customers',
    ],
    steps: [
      {
        heading: 'Create a promo first',
        body: 'Under Promo Codes, add the redeemable code with percentage/flat discount, min order, usage limits, and schedule. Offers cannot be saved without picking one of your branch promos.',
      },
      {
        heading: 'Link it to an offer',
        body: 'On Offers → New Offer, select the promo, then write a title and optional description for the restaurant page. Discount and min order are copied from the promo. You can override the offer display schedule.',
      },
      {
        heading: 'What customers see',
        body: 'Active offers with an active linked promo appear on your restaurant page (and power Offers filters). The card shows the discount and “Use code CODE”. Seeing it does not change cart pricing by itself.',
      },
      {
        heading: 'Checkout',
        body: 'Customers apply the same promo code at checkout. That is what reduces the bill and your store net payout — not the offer record alone.',
      },
    ],
  },
};

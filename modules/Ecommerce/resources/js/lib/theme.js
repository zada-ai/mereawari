// The storefront is designed for a light page; the admin panel's dark mode (set from the OS preference) would turn Bootstrap's
// headings and inputs pale-on-white here. Pin light while a marketplace page is up and give the admin theme back afterwards.
let adminTheme = null;

export function pinLightTheme() {
  const root = document.documentElement;
  if (adminTheme === null) adminTheme = root.getAttribute('data-bs-theme') || '';
  root.setAttribute('data-bs-theme', 'light');
}

export function releaseTheme() {
  if (adminTheme) document.documentElement.setAttribute('data-bs-theme', adminTheme);
  adminTheme = null;
}

/** Give the admin theme back only when no marketplace page is left on screen (the next page pins it again). */
export function releaseThemeSoon() {
  setTimeout(() => { if (!document.querySelector('.ecommerce-customer-layout')) releaseTheme(); }, 0);
}

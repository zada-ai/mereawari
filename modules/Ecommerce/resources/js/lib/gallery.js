// Same test as the customer app (colour, color, couleur, اللون), so all three agree on which option is the colour.
const isColourName = (name) => /colo|coul|لون/i.test(String(name || ''));

/**
 * The photos to show for the choices made so far. A photo may say which colour it shows (`color`); when a colour is chosen
 * its photos come first and photos of OTHER colours are left out, while untagged photos (size chart, packaging) stay.
 * Photos tagged to one variant (older data) still lead for that variant. If nothing is tagged for the chosen colour, every
 * photo is shown in its original order, so a product whose sellers never tagged photos behaves exactly as before.
 * A photo whose colour is not one of the product's colours counts as untagged (the seller renamed or removed that colour).
 */
export function galleryImages(product, selection, variant) {
  const images = product?.images || [];
  const colourAt = (product?.options || []).findIndex((o) => isColourName(o.name));
  if (colourAt < 0) return orderForVariant(images, variant);
  const known = new Set((product.options[colourAt].values || []).map((v) => String(v).toLowerCase()));
  const chosen = selection?.[colourAt] ? String(selection[colourAt]).toLowerCase() : null;
  const tag = (i) => (i.color && known.has(String(i.color).toLowerCase()) ? String(i.color).toLowerCase() : null);
  if (!chosen) return orderForVariant(images, variant);

  const mine = images.filter((i) => tag(i) === chosen || (!tag(i) && variant && i.variant_id === variant.id));
  const tagged = mine.filter((i) => tag(i) === chosen);
  if (!tagged.length) return orderForVariant(images, variant);
  const shared = images.filter((i) => !tag(i) && !mine.includes(i));

  return [...mine, ...shared];
}

function orderForVariant(images, variant) {
  const own = variant ? images.filter((i) => i.variant_id === variant.id) : [];

  return [...own, ...images.filter((i) => !own.includes(i))];
}

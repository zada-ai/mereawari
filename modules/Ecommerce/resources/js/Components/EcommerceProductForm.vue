<script>
/**
 * Product editor shared by the admin panel and the seller portal.
 *
 * Self-styled (epf-* classes) so it renders the same under the admin's Bootstrap theme and the
 * store portal's design system. It only knows URLs and props; the page around it provides the layout.
 *
 * Variants are generated from the option values (size x colour ...). A product without options
 * edits one plain variant.
 */
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import Swal from 'sweetalert2';

const KEY_SEP = '\u0001';
const comboKey = (values) => values.join(KEY_SEP);
// Values of the option called Colour / Color, so each photo can say which colour it shows.
const colorsOf = (options) => options.filter((o) => /colo|coul|لون/i.test(o.name || '')).flatMap((o) => o.values.map((v) => v.trim()).filter(Boolean));

export default {
  props: {
    product: { type: Object, default: null },
    categories: { type: Array, default: () => [] },
    brands: { type: Array, default: () => [] },
    statuses: { type: Array, default: () => ['draft', 'active', 'hidden'] },
    limits: { type: Object, default: () => ({ options: 3, values: 30, variants: 100 }) },
    // { create: url, update: url (with :id), imageAdd: url (with :id), imageRemove: url (with :id and :imageId), edit: url (with :id), back: url }
    urls: { type: Object, required: true },
    appFor: { type: String, default: '' },
    allowDemoEditing: { type: Boolean, default: false },
  },
  data() {
    const p = this.product;
    const options = (p?.options || []).map((o) => ({ name: o.name, values: [...o.values], draft: '' }));

    return {
      form: {
        name: p?.name || '',
        category_id: p?.category_id || '',
        brand_id: p?.brand_id || '',
        status: p?.status || 'draft',
        description: p?.description || '',
        sort_order: p?.sort_order ?? 0,
        weight_grams: p?.weight_grams ?? '',
        length_cm: p?.length_cm ?? '',
        width_cm: p?.width_cm ?? '',
        height_cm: p?.height_cm ?? '',
        // '' = inherit from category, '1' = returnable, '0' = not returnable
        is_returnable: p?.is_returnable === null || p?.is_returnable === undefined ? '' : p.is_returnable ? '1' : '0',
      },
      specs: (p?.specs || []).map((s) => ({ ...s })),
      options,
      variants: (p?.variants || []).map((v) => ({
        id: v.id,
        sku: v.sku,
        price: v.price,
        compare_at_price: v.compare_at_price ?? '',
        stock_qty: v.stock_qty,
        reserved_qty: v.reserved_qty || 0,
        weight_grams: v.weight_grams ?? '',
        is_active: !!v.is_active,
        options: [...(v.options || [])],
      })),
      lastCombos: null,
      images: (p?.images || []).map((i) => ({ ...i, color: i.color || '' })),
      uploadColor: '',
      // Colours the server already knows; a photo can only be tied to one of these.
      savedColorValues: colorsOf(options),
      saving: false,
      uploading: false,
      errors: {},
      bulk: { price: '', stock: '' },
    };
  },
  computed: {
    isEdit() {
      return !!this.product?.id;
    },
    cleanOptions() {
      return this.options
        .map((o) => ({ name: o.name.trim(), values: o.values.map((v) => v.trim()).filter(Boolean) }))
        .filter((o) => o.name && o.values.length);
    },
    // The product's colour values (an option called Colour / Color), so each photo can say which colour it shows.
    colorValues() {
      return colorsOf(this.cleanOptions);
    },
    // Colours in the form that are not saved yet; photos cannot use them until the product is saved.
    unsavedColors() {
      return this.colorValues.filter((c) => !this.savedColorValues.includes(c));
    },
    hasOptions() {
      return this.cleanOptions.length > 0;
    },
    errorList() {
      return Object.values(this.errors).flat();
    },
  },
  created() {
    if (!this.variants.length) {
      this.variants = [this.blankVariant([])];
    }
    this.lastCombos = new Set(this.cartesian(this.cleanOptions).map(comboKey));
  },
  watch: {
    options: {
      deep: true,
      handler() {
        this.rebuildVariants();
      },
    },
  },
  methods: {
    blankVariant(values) {
      return {
        id: null,
        sku: '',
        price: '',
        compare_at_price: '',
        stock_qty: 0,
        reserved_qty: 0,
        weight_grams: '',
        is_active: true,
        options: values,
      };
    },
    cartesian(options) {
      if (!options.length) return [[]];
      return options.reduce(
        (acc, option) => acc.flatMap((combo) => option.values.map((value) => [...combo, value])),
        [[]],
      );
    },
    /** Keep the rows the seller already edited; add rows only for combinations that are new. */
    rebuildVariants() {
      const combos = this.cartesian(this.cleanOptions);
      const keys = new Set(combos.map(comboKey));
      const previous = this.lastCombos || new Set();
      const byKey = new Map(this.variants.map((v) => [comboKey(v.options), v]));

      // Going from a plain product to its first option: the plain row becomes the first combination.
      const wasPlain = this.variants.length === 1 && this.variants[0].options.length === 0;
      const next = [];

      combos.forEach((combo, index) => {
        const key = comboKey(combo);
        if (byKey.has(key)) {
          next.push(byKey.get(key));
        } else if (wasPlain && index === 0 && combo.length) {
          next.push({ ...this.variants[0], options: combo });
        } else if (!previous.has(key)) {
          next.push(this.blankVariant(combo));
        }
      });

      // A row the seller deleted stays deleted until its combination is re-created.
      this.variants = next.length ? next : [this.blankVariant([])];
      this.lastCombos = keys;
    },
    addOption() {
      if (this.options.length < this.limits.options) {
        this.options.push({ name: '', values: [], draft: '' });
      }
    },
    removeOption(index) {
      this.options.splice(index, 1);
    },
    addValues(option) {
      const parts = option.draft.split(',').map((v) => v.trim()).filter(Boolean);
      parts.forEach((value) => {
        const exists = option.values.some((v) => v.toLowerCase() === value.toLowerCase());
        if (!exists && option.values.length < this.limits.values) option.values.push(value);
      });
      option.draft = '';
    },
    removeValue(option, index) {
      option.values.splice(index, 1);
    },
    removeVariant(index) {
      if (this.variants.length > 1) this.variants.splice(index, 1);
    },
    variantLabel(variant) {
      return variant.options.length ? variant.options.join(' / ') : 'Default';
    },
    suggestSkus() {
      const base = (this.form.name || 'ITEM').toUpperCase().replace(/[^A-Z0-9]+/g, '').slice(0, 8) || 'ITEM';
      this.variants.forEach((v, i) => {
        if (!v.sku) {
          const suffix = v.options.map((o) => o.toUpperCase().replace(/[^A-Z0-9]+/g, '').slice(0, 3)).join('-');
          v.sku = [base, suffix || String(i + 1).padStart(2, '0')].filter(Boolean).join('-');
        }
      });
    },
    applyBulk() {
      this.variants.forEach((v) => {
        if (this.bulk.price !== '') v.price = this.bulk.price;
        if (this.bulk.stock !== '') v.stock_qty = Math.max(this.bulk.stock, v.reserved_qty);
      });
    },
    addSpec() {
      this.specs.push({ name: '', value: '' });
    },
    payload() {
      const nullable = (v) => (v === '' || v === null || v === undefined ? null : v);
      return {
        category_id: this.form.category_id,
        brand_id: nullable(this.form.brand_id),
        name: this.form.name,
        description: nullable(this.form.description),
        status: this.form.status,
        sort_order: this.form.sort_order || 0,
        weight_grams: nullable(this.form.weight_grams),
        length_cm: nullable(this.form.length_cm),
        width_cm: nullable(this.form.width_cm),
        height_cm: nullable(this.form.height_cm),
        is_returnable: this.form.is_returnable === '' ? null : this.form.is_returnable === '1',
        specs: this.specs.filter((s) => s.name.trim() && s.value.trim()),
        options: this.cleanOptions,
        variants: this.variants.map((v) => ({
          id: v.id,
          sku: v.sku,
          price: v.price,
          compare_at_price: nullable(v.compare_at_price),
          stock_qty: v.stock_qty === '' ? 0 : v.stock_qty,
          weight_grams: nullable(v.weight_grams),
          is_active: v.is_active,
          options: v.options,
        })),
      };
    },
    url(template, params = {}) {
      return Object.entries(params).reduce((u, [k, v]) => u.replace(`:${k}`, v), template);
    },
    async save() {
      if (this.appFor === 'demo' && !this.allowDemoEditing) {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }
      this.saving = true;
      this.errors = {};
      try {
        if (this.isEdit) {
          const { data } = await axios.post(this.url(this.urls.update, { id: this.product.id }), this.payload());
          this.applySaved(data.product);
          this.savedColorValues = this.colorValues;
          if (!this.savedColorValues.includes(this.uploadColor)) this.uploadColor = '';
          Swal.fire({ icon: 'success', title: data.successMessage, timer: 1400, showConfirmButton: false });
        } else {
          const { data } = await axios.post(this.urls.create, this.payload());
          await Swal.fire({ icon: 'success', title: data.successMessage, text: 'Now add photos.', timer: 1600, showConfirmButton: false });
          router.visit(this.url(this.urls.edit, { id: data.product.id }));
        }
      } catch (error) {
        if (error.response?.status === 422) {
          this.errors = error.response.data.errors || { _: [error.response.data.message || 'Please check the form.'] };
        } else {
          Swal.fire('Error', error.response?.data?.alertMessage || 'Could not save the product.', 'error');
        }
      } finally {
        this.saving = false;
      }
    },
    /** Pick up server-assigned ids (new variants) without losing the editor state. */
    applySaved(product) {
      this.variants = product.variants.map((v) => ({
        id: v.id,
        sku: v.sku,
        price: v.price,
        compare_at_price: v.compare_at_price ?? '',
        stock_qty: v.stock_qty,
        reserved_qty: v.reserved_qty || 0,
        weight_grams: v.weight_grams ?? '',
        is_active: !!v.is_active,
        options: [...(v.options || [])],
      }));
      this.lastCombos = new Set(this.variants.map((v) => comboKey(v.options)));
    },
    async uploadImages(event) {
      const files = [...(event.target.files || [])];
      event.target.value = '';
      if (!files.length || !this.isEdit) return;
      this.uploading = true;
      try {
        for (const file of files) {
          const body = new FormData();
          body.append('image', file);
          if (this.uploadColor) body.append('color_value', this.uploadColor);
          const { data } = await axios.post(this.url(this.urls.imageAdd, { id: this.product.id }), body);
          this.images.push({ id: data.image.id, url: data.image.url, color: data.image.color || '' });
        }
      } catch (error) {
        const msg = error.response?.data?.errors?.image?.[0] || error.response?.data?.errors?.color_value?.[0] || error.response?.data?.alertMessage || 'Upload failed.';
        Swal.fire('Error', msg, 'error');
      } finally {
        this.uploading = false;
      }
    },
    async setImageColor(image, color) {
      const before = image.color;
      image.color = color;
      try {
        await axios.patch(this.url(this.urls.imageUpdate, { id: this.product.id, imageId: image.id }), { color_value: color || null });
      } catch (error) {
        image.color = before;
        Swal.fire('Error', error.response?.data?.errors?.color_value?.[0] || 'Could not update the photo.', 'error');
      }
    },
    async removeImage(image) {
      try {
        await axios.delete(this.url(this.urls.imageRemove, { id: this.product.id, imageId: image.id }));
        this.images = this.images.filter((i) => i.id !== image.id);
      } catch (error) {
        Swal.fire('Error', 'Could not remove the image.', 'error');
      }
    },
  },
};
</script>

<template>
  <form class="epf" @submit.prevent="save">
    <div v-if="errorList.length" class="epf-alert" role="alert">
      <strong>Please fix the following:</strong>
      <ul>
        <li v-for="(msg, i) in errorList" :key="i">{{ msg }}</li>
      </ul>
    </div>

    <section class="epf-card">
      <h3>Basics</h3>
      <div class="epf-grid">
        <label class="epf-span2">Name
          <input v-model="form.name" type="text" maxlength="255" required />
        </label>
        <label>Category
          <select v-model="form.category_id" required>
            <option value="" disabled>Select category</option>
            <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.label }}</option>
          </select>
        </label>
        <label>Brand
          <select v-model="form.brand_id">
            <option value="">No brand</option>
            <option v-for="b in brands" :key="b.id" :value="b.id">{{ b.name }}</option>
          </select>
        </label>
        <label>Status
          <select v-model="form.status">
            <option v-for="s in statuses" :key="s" :value="s">{{ s.charAt(0).toUpperCase() + s.slice(1) }}</option>
          </select>
          <small>Only active products are visible to customers.</small>
        </label>
        <label>Returns
          <select v-model="form.is_returnable">
            <option value="">Follow category</option>
            <option value="1">Returnable</option>
            <option value="0">Not returnable</option>
          </select>
        </label>
        <label class="epf-span2">Description
          <textarea v-model="form.description" rows="4" />
        </label>
      </div>
    </section>

    <section class="epf-card">
      <h3>Options</h3>
      <p class="epf-hint">Add options like Size or Colour when the product comes in versions. Each combination becomes its own SKU with its own price and stock.</p>
      <div v-for="(option, i) in options" :key="i" class="epf-option">
        <div class="epf-option-head">
          <input v-model="option.name" type="text" placeholder="Option name (e.g. Size)" maxlength="60" />
          <button type="button" class="epf-link epf-danger" @click="removeOption(i)">Remove</button>
        </div>
        <div class="epf-chips">
          <span v-for="(value, j) in option.values" :key="value" class="epf-chip">
            {{ value }}
            <button type="button" aria-label="Remove value" @click="removeValue(option, j)">×</button>
          </span>
          <input
            v-model="option.draft"
            type="text"
            class="epf-chip-input"
            placeholder="Type a value, press Enter (commas add several)"
            @keydown.enter.prevent="addValues(option)"
            @blur="addValues(option)"
          />
        </div>
      </div>
      <button v-if="options.length < limits.options" type="button" class="epf-btn" @click="addOption">+ Add option</button>
    </section>

    <section class="epf-card">
      <div class="epf-row-between">
        <h3>{{ hasOptions ? `Variants (${variants.length})` : 'Price & stock' }}</h3>
        <button type="button" class="epf-link" @click="suggestSkus">Fill empty SKUs</button>
      </div>

      <div v-if="hasOptions && variants.length > 1" class="epf-bulk">
        <span>Apply to all:</span>
        <input v-model="bulk.price" type="number" min="0" step="any" placeholder="Price" />
        <input v-model="bulk.stock" type="number" min="0" step="1" placeholder="Stock" />
        <button type="button" class="epf-btn" @click="applyBulk">Apply</button>
      </div>

      <div class="epf-table-wrap">
        <table class="epf-table">
          <thead>
            <tr>
              <th v-if="hasOptions">Variant</th>
              <th>SKU</th>
              <th>Price</th>
              <th>Compare-at</th>
              <th>Stock</th>
              <th>Weight (g)</th>
              <th>On</th>
              <th v-if="hasOptions" />
            </tr>
          </thead>
          <tbody>
            <tr v-for="(v, i) in variants" :key="v.id || variantLabel(v) + i">
              <td v-if="hasOptions" class="epf-label">{{ variantLabel(v) }}</td>
              <td><input v-model="v.sku" type="text" maxlength="100" required /></td>
              <td><input v-model="v.price" type="number" min="0" step="any" required /></td>
              <td><input v-model="v.compare_at_price" type="number" min="0" step="any" /></td>
              <td>
                <input v-model="v.stock_qty" type="number" :min="v.reserved_qty || 0" step="1" required />
                <small v-if="v.reserved_qty" class="epf-hint">{{ v.reserved_qty }} held</small>
              </td>
              <td><input v-model="v.weight_grams" type="number" min="0" step="1" /></td>
              <td><input v-model="v.is_active" type="checkbox" /></td>
              <td v-if="hasOptions">
                <button type="button" class="epf-link epf-danger" :disabled="variants.length === 1" @click="removeVariant(i)">Remove</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section class="epf-card">
      <h3>Shipping</h3>
      <p class="epf-hint">Used to size the parcel for delivery. Leave blank if unknown.</p>
      <div class="epf-grid epf-grid4">
        <label>Weight (g)<input v-model="form.weight_grams" type="number" min="0" step="1" /></label>
        <label>Length (cm)<input v-model="form.length_cm" type="number" min="0" step="any" /></label>
        <label>Width (cm)<input v-model="form.width_cm" type="number" min="0" step="any" /></label>
        <label>Height (cm)<input v-model="form.height_cm" type="number" min="0" step="any" /></label>
      </div>
    </section>

    <section class="epf-card">
      <div class="epf-row-between">
        <h3>Specifications</h3>
        <button type="button" class="epf-link" @click="addSpec">+ Add</button>
      </div>
      <div v-for="(spec, i) in specs" :key="i" class="epf-spec">
        <input v-model="spec.name" type="text" placeholder="e.g. Material" maxlength="100" />
        <input v-model="spec.value" type="text" placeholder="e.g. 100% cotton" maxlength="255" />
        <button type="button" class="epf-link epf-danger" @click="specs.splice(i, 1)">Remove</button>
      </div>
      <p v-if="!specs.length" class="epf-hint">No specifications yet.</p>
    </section>

    <section class="epf-card">
      <h3>Photos</h3>
      <p v-if="!isEdit" class="epf-hint">Save the product first, then add photos.</p>
      <template v-else>
        <div class="epf-images">
          <figure v-for="image in images" :key="image.id">
            <img :src="image.url" alt="" />
            <select v-if="savedColorValues.length" class="epf-photo-color" :value="image.color" :aria-label="'Colour this photo shows'" @change="setImageColor(image, $event.target.value)">
              <option value="">All colours</option>
              <option v-for="c in savedColorValues" :key="c" :value="c">{{ c }}</option>
            </select>
            <button type="button" class="epf-link epf-danger" @click="removeImage(image)">Remove</button>
          </figure>
        </div>
        <p v-if="savedColorValues.length" class="epf-hint">Pick the colour each photo shows, so shoppers see the right photos when they choose a colour. Leave "All colours" for photos that fit every colour.</p>
        <p v-if="unsavedColors.length" class="epf-hint">Save the product to pick photos for the new colour{{ unsavedColors.length > 1 ? 's' : '' }}: {{ unsavedColors.join(', ') }}.</p>
        <label v-if="savedColorValues.length" class="epf-hint">New photos show:
          <select v-model="uploadColor" class="epf-photo-color"><option value="">All colours</option><option v-for="c in savedColorValues" :key="c" :value="c">{{ c }}</option></select>
        </label>
        <label class="epf-btn epf-upload">
          {{ uploading ? 'Uploading…' : '+ Add photos' }}
          <input type="file" accept="image/*" multiple hidden :disabled="uploading" @change="uploadImages" />
        </label>
      </template>
    </section>

    <div class="epf-actions">
      <a :href="urls.back" class="epf-btn">Cancel</a>
      <button type="submit" class="epf-btn epf-primary" :disabled="saving">{{ saving ? 'Saving…' : isEdit ? 'Save changes' : 'Create product' }}</button>
    </div>
  </form>
</template>

<style scoped>
.epf {
  --epf-bg: var(--vz-card-bg, var(--sp-surface, #fff));
  --epf-text: var(--vz-body-color, var(--sp-text, inherit));
  --epf-border: var(--vz-border-color, var(--sp-border, rgba(128, 128, 128, 0.3)));
  --epf-accent: var(--vz-primary, var(--sp-primary, #405189));
  display: flex; flex-direction: column; gap: 16px; color: var(--epf-text);
}
.epf-card { background: var(--epf-bg); color: var(--epf-text); border: 1px solid var(--epf-border); border-radius: 10px; padding: 16px; }
.epf-card h3 { font-size: 15px; font-weight: 600; margin: 0 0 12px; }
.epf-hint { font-size: 12px; opacity: 0.7; margin: 0 0 10px; }
.epf-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
.epf-grid4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
.epf-span2 { grid-column: span 2; }
.epf label { display: flex; flex-direction: column; gap: 4px; font-size: 13px; font-weight: 500; }
.epf label small { font-weight: 400; opacity: 0.65; }
.epf input[type='text'], .epf input[type='number'], .epf select, .epf textarea {
  width: 100%; padding: 8px 10px; border: 1px solid var(--epf-border); border-radius: 6px;
  background: transparent; color: inherit; font: inherit; box-sizing: border-box;
}
.epf select option { color: #111; background: #fff;
}
.epf-row-between { display: flex; justify-content: space-between; align-items: center; }
.epf-option { border: 1px dashed var(--epf-border); border-radius: 8px; padding: 10px; margin-bottom: 10px; }
.epf-option-head { display: flex; gap: 8px; align-items: center; margin-bottom: 8px; }
.epf-chips { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.epf-chip { display: inline-flex; align-items: center; gap: 4px; padding: 3px 8px; border-radius: 999px; background: rgba(128, 140, 200, 0.22); font-size: 12px; }
.epf-chip button { border: 0; background: transparent; cursor: pointer; font-size: 14px; line-height: 1; color: inherit; }
.epf-chip-input { flex: 1 1 220px; min-width: 160px; }
.epf-bulk { display: flex; gap: 8px; align-items: center; margin-bottom: 10px; flex-wrap: wrap; }
.epf .epf-bulk input { width: 110px; }
.epf-table-wrap { overflow-x: auto; }
.epf-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.epf-table th { text-align: left; font-weight: 600; padding: 6px; white-space: nowrap; }
.epf-table td { padding: 4px 6px; vertical-align: top; }
.epf-table td input[type='text'], .epf-table td input[type='number'] { min-width: 90px; }
.epf-label { white-space: nowrap; font-weight: 500; padding-top: 12px; }
.epf-spec { display: grid; grid-template-columns: 1fr 1.5fr auto; gap: 8px; margin-bottom: 8px; align-items: center; }
.epf-images { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 12px; }
.epf-images figure { margin: 0; width: 110px; text-align: center; }
.epf-photo-color { width: 100%; margin: 4px 0; font-size: 12px; padding: 3px 4px; }
.epf-images img { width: 110px; height: 110px; object-fit: cover; border-radius: 8px; border: 1px solid var(--epf-border); }
.epf-actions { display: flex; justify-content: flex-end; gap: 10px; }
.epf-btn { display: inline-flex; align-items: center; padding: 8px 14px; border-radius: 6px; border: 1px solid var(--epf-border); background: transparent; color: inherit; cursor: pointer; text-decoration: none; font-size: 13px; }
.epf-primary { background: var(--epf-accent); border-color: var(--epf-accent); color: #fff; }
.epf-primary:disabled { opacity: 0.6; cursor: wait; }
.epf-upload { cursor: pointer; }
.epf-link { border: 0; background: transparent; padding: 0; cursor: pointer; color: var(--epf-accent); font-size: 13px; }
.epf-danger { color: #d6455d; }
.epf-link:disabled { opacity: 0.4; cursor: not-allowed; }
.epf-alert { border: 1px solid #d6455d; background: rgba(214, 69, 93, 0.08); border-radius: 8px; padding: 10px 14px; font-size: 13px; }
.epf-alert ul { margin: 6px 0 0; padding-left: 18px; }
@media (max-width: 720px) {
  .epf-grid, .epf-grid4 { grid-template-columns: 1fr; }
  .epf-span2 { grid-column: span 1; }
  .epf-spec { grid-template-columns: 1fr; }
}
</style>

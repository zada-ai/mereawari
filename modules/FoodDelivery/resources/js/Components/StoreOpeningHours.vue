<script>
export const WEEKDAYS = [
  { value: 0, label: 'Sunday' },
  { value: 1, label: 'Monday' },
  { value: 2, label: 'Tuesday' },
  { value: 3, label: 'Wednesday' },
  { value: 4, label: 'Thursday' },
  { value: 5, label: 'Friday' },
  { value: 6, label: 'Saturday' },
];

export function defaultOpeningHours() {
  return WEEKDAYS.map((day) => ({
    day_of_week: day.value,
    open_time: '09:00',
    close_time: '22:00',
    is_closed: false,
  }));
}

export function normalizeOpeningHours(existing) {
  const byDay = {};
  (existing || []).forEach((row) => {
    byDay[row.day_of_week] = {
      day_of_week: row.day_of_week,
      open_time: (row.open_time || '09:00').slice(0, 5),
      close_time: (row.close_time || '22:00').slice(0, 5),
      is_closed: Boolean(row.is_closed),
    };
  });

  return WEEKDAYS.map((day) => byDay[day.value] || {
    day_of_week: day.value,
    open_time: '09:00',
    close_time: '22:00',
    is_closed: false,
  });
}

export default {
  props: {
    modelValue: {
      type: Array,
      required: true,
    },
  },
  emits: ['update:modelValue'],
  setup() {
    return { weekdays: WEEKDAYS };
  },
  methods: {
    dayLabel(dayOfWeek) {
      return this.weekdays.find((d) => d.value === dayOfWeek)?.label || '';
    },
    updateDay(index, field, value) {
      const next = this.modelValue.map((row, i) => (i === index ? { ...row, [field]: value } : row));
      this.$emit('update:modelValue', next);
    },
    copyMondayToAll() {
      const monday = this.modelValue.find((r) => r.day_of_week === 1) || this.modelValue[1];
      const next = this.modelValue.map((row) => ({
        ...row,
        open_time: monday.open_time,
        close_time: monday.close_time,
        is_closed: monday.is_closed,
      }));
      this.$emit('update:modelValue', next);
    },
  },
};
</script>

<template>
  <div>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
      <label class="form-label mb-0">Opening hours <span class="text-danger">*</span></label>
      <button type="button" class="btn btn-soft-secondary btn-sm" @click="copyMondayToAll">
        Copy Monday to all days
      </button>
    </div>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Day</th>
            <th style="width:130px">Opens</th>
            <th style="width:130px">Closes</th>
            <th>Closed</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(row, index) in modelValue" :key="row.day_of_week">
            <td class="fw-medium">{{ dayLabel(row.day_of_week) }}</td>
            <td>
              <input
                type="time"
                class="form-control form-control-sm"
                :value="row.open_time"
                :disabled="row.is_closed"
                @input="updateDay(index, 'open_time', $event.target.value)"
              />
            </td>
            <td>
              <input
                type="time"
                class="form-control form-control-sm"
                :value="row.close_time"
                :disabled="row.is_closed"
                @input="updateDay(index, 'close_time', $event.target.value)"
              />
            </td>
            <td>
              <input
                class="form-check-input"
                type="checkbox"
                :checked="row.is_closed"
                @change="updateDay(index, 'is_closed', $event.target.checked)"
              />
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

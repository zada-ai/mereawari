<script>
import { Link, Head, useForm, router } from '@inertiajs/vue3';
export default {
  components: {
    Link
  },
  props: {
    title: {
      type: String,
      default: "",
    },
    pageTitle: {
      type: String,
      default: "",
    },
    pageLink: {
      type: String,
      default: "",
    }
  },
};
</script>



<template>
  <BRow>
    <BCol cols="12">
      <div class="page-title-box d-sm-flex align-items-center justify-content-between mb-3">
        <h4 class="mb-sm-0 page-title">{{ title }}</h4>
        <div class="page-title-right">
          <ol class="breadcrumb m-0">
            <li class="breadcrumb-item">
              <Link  :href="pageLink"> {{ pageTitle }} </Link>
            </li>
            <li class="breadcrumb-item active">{{ title }}</li>
          </ol>
        </div>
      </div>
    </BCol>
  </BRow>
</template>

<style scoped>
.page-title-box {
  padding-bottom: 0.25rem;
}

.page-title {
  font-size: 1.375rem;
  font-weight: 600;
  letter-spacing: -0.02em;
  color: #0f172a;
}

.breadcrumb {
  font-size: 0.75rem;
}

.breadcrumb-item + .breadcrumb-item::before {
  color: #94a3b8;
}

.breadcrumb-item a {
  color: #64748b;
  text-decoration: none;
  transition: color 150ms ease;
}

.breadcrumb-item a:hover {
  color: #3b4b7a;
}

.breadcrumb-item.active {
  color: #0f172a;
  font-weight: 500;
}
</style>

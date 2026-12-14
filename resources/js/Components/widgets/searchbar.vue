<template>
  <div class="searchBox" :class="{ expanded: isExpanded }" @click.stop="expandSearchBox">
    <input
      class="searchInput"
      type="text"
      :placeholder="$t(placeholder)"
      v-model="searchQuery"
      @input="handleInput"
    />
    <button v-if="searchQuery" class="closeButton" @click="clearSearch">
      &times;
    </button>
    <button class="searchButton" @click="performSearch">
      <i class="ri-search-line search-icon"></i>
    </button>
    
  </div>
</template>

<script>
import { debounce } from 'lodash';
import { ref, watch, onMounted } from "vue";
export default {
  props: {
    placeholder: {
      type: String,
      default: 'Search...'
    }
  },
  data() {
    return {
      searchQuery: '',
      isExpanded: false,
    };
  },
  methods: {
    performSearch() {
      this.$emit('search',this.searchQuery);
    },
    expandSearchBox() {
      this.isExpanded = true;
      document.addEventListener('click', this.handleOutsideClick);
    },
    handleOutsideClick(event) {
      if (!this.$el.contains(event.target)) {
        this.isExpanded = false;
        document.removeEventListener('click', this.handleOutsideClick);
      }
    },
    
    handleInput: debounce(function () {
      this.$emit('search',this.searchQuery);
    }, 300),

    clearSearch() {
      this.searchQuery = '';
      this.$emit('search',this.searchQuery);
      this.isExpanded = false;
      document.removeEventListener('click', this.handleOutsideClick);
    },
  },
};
</script>

<style scoped>
.searchBox {
  background: #ffffff;
  height: 36px;
  border-radius: 999px;
  border: 1px solid rgba(15, 23, 42, 0.12);
  right: 0;
  overflow: hidden;
  display: flex;
  align-items: center;
  transition: width 200ms ease, border-color 150ms ease, box-shadow 150ms ease;
  width: 36px;
  box-shadow: none;
}

.searchBox:hover,
.searchBox.expanded {
  border-color: #3b4b7a;
}

.searchBox.expanded {
  width: 240px;
  box-shadow: 0 0 0 3px rgba(59, 75, 122, 0.1);
}

.searchButton {
  color: #64748b;
  width: 34px;
  height: 34px;
  border-radius: 50%;
  background: transparent;
  display: flex;
  justify-content: center;
  align-items: center;
  transition: color 150ms ease, background 150ms ease;
  border: none;
  position: relative;
  left: -1px;
}

.searchButton:hover {
  color: #0f172a;
  background: #f8fafc;
}

.expanded .searchButton {
  color: #3b4b7a;
  width: 34px;
  height: 34px;
  border-radius: 50%;
  background: transparent;
  display: flex;
  justify-content: start;
  align-items: center;
  border: none;
  position: relative;
  left: 0;
}

.searchInput {
  border: none;
  background: none;
  outline: none;
  color: #0f172a;
  font-size: 13px;
  transition: width 200ms ease;
  line-height: 36px;
  width: 0;
  transform-origin: right;
  flex-grow: 1;
  padding: 0 10px;
  font-family: inherit;
}

.searchBox.expanded .searchInput {
  width: 100%;
}

.closeButton {
  background: none;
  border: none;
  color: #94a3b8;
  font-size: 18px;
  cursor: pointer;
  padding: 0 8px;
  display: flex;
  align-items: center;
  transition: color 150ms ease;
}

.closeButton:hover {
  color: #0f172a;
}

.searchBox:not(.expanded) .searchInput,
.searchBox:not(.expanded) .closeButton {
  display: none;
}

@media screen and (max-width: 620px) {
  .searchBox.expanded {
    width: 150px;
  }
}
</style>


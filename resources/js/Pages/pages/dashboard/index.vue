<script>
import { Link, Head, router, usePage } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import { ref, onMounted, watch, computed } from "vue";
import axios from "axios";
import getChartColorsArray from "@/common/getChartColorsArray";
import { formatAdminDateTime, getAdminTimezone } from "@/common/adminDateTime";
import { useSharedState } from '@/composables/useSharedState';
import { useI18n } from 'vue-i18n';
import { layoutComputed } from "@/state/helpers";
import { mapGetters } from 'vuex';
import Warning from "@/Components/warning.vue";
import Swal from "sweetalert2";

const money = (value) => {
  const n = Number(value);
  return Number.isFinite(n) ? n.toFixed(2) : '0.00';
};

export default {
  props: {
    firebaseConfig: Object,
  },
  data() {
    return {
      agent_addons: window.agent_addons,
      franchise_addons: window.franchise_addons,
    };
  },
  computed: {
    ...layoutComputed,
    ...mapGetters(['permissions']),
    layoutType: {
      get() {
        return this.$store ? this.$store.state.layout.layoutType : {} || {};
      },
    },
  },
  components: {
    Layout,
    PageHeader,
    Head,
    Link,
    Warning,
  },
  setup(props) {
    const { t } = useI18n();
    const page = usePage();
    const adminTimezone = computed(() => getAdminTimezone(page.props));
    const { playAudioOnce, selectedLocation } = useSharedState();

    const loading = ref(true);
    const series = ref([]);
    const chartOptions = ref({});
    const overall = ref([]);
    const overallChartOptions = ref({});
    const cancellation = ref([]);
    const cancelChartOptions = ref({});
    const sosRequests = ref([]);
    const seriesOverallTrip = ref([]);
    const cancelledtrips = ref({
      auto_cancelled: 0,
      user_cancelled: 0,
      driver_cancelled: 0,
      dispatcher_cancelled: 0,
      total_cancelled: 0,
    });
    const chartOptionsOverallTrip = ref({});
    const earningData = {
      card: 0,
      cash: 0,
      wallet: 0,
      total: 0,
      admin_commision: 0,
      driver_commision: 0,
    };
    const agentEarnings = ref({ ...earningData });
    const agentEarningsChartOptions = ref({});
    const franchiseEarnings = ref({ ...earningData });
    const franchiseEarningsChartOptions = ref({});
    const todayEarnings = ref({ ...earningData });
    const overallEarnings = ref({ ...earningData });
    const agentOverall = ref([]);
    const franchiseOverall = ref([]);
    const todayTripCounts = ref({ completed: 0, cancelled: 0, scheduled: 0 });
    const overallTripCounts = ref({ completed: 0, cancelled: 0, scheduled: 0 });

    const totalDrivers = ref({
      approved: 0,
      declined: 0,
      approve_percentage: 0,
      decline_percentage: 0,
      total: 0,
    });
    const totalUsers = ref(0);
    const currencySymbol = ref('');

    const driverStatus = ref({
      total: 0,
      online: 0,
      offline: 0,
      busy: 0,
      available: 0,
      approved: 0,
      pending_approval: 0,
    });
    const tripStatusCounts = ref({
      requested: 0,
      accepted: 0,
      arrived: 0,
      started: 0,
      completed: 0,
      cancelled: 0,
      scheduled: 0,
    });
    const recentTrips = ref([]);
    const recentActivity = ref([]);

    const tripsPerDay = ref({ labels: [], values: [] });
    const tripsChartOptions = ref({});
    const tripsSeries = ref([{ name: 'Trips', data: [] }]);
    const revenuePerZone = ref({ labels: [], values: [] });
    const revenueChartOptions = ref({});
    const cancellationReasons = ref({ labels: [], values: [] });
    const cancellationReasonsChartOptions = ref({});

    const locationParams = () => ({
      service_location_id: selectedLocation.value || 'all',
    });

    const statusBadgeClass = (status) => {
      const map = {
        completed: 'dash-badge dash-badge--success',
        cancelled: 'dash-badge dash-badge--danger',
        scheduled: 'dash-badge dash-badge--info',
        started: 'dash-badge dash-badge--primary',
        arrived: 'dash-badge dash-badge--warning',
        accepted: 'dash-badge dash-badge--primary',
        requested: 'dash-badge dash-badge--muted',
      };
      return map[status] || 'dash-badge dash-badge--muted';
    };

    const activityDotClass = (event) => {
      const map = {
        completed: 'dash-timeline__dot--success',
        cancelled: 'dash-timeline__dot--danger',
        started: 'dash-timeline__dot--primary',
        arrived: 'dash-timeline__dot--warning',
        accepted: 'dash-timeline__dot--info',
        requested: 'dash-timeline__dot--muted',
      };
      return map[event] || 'dash-timeline__dot--muted';
    };

    const fetchNewAnalytics = async () => {
      try {
        const { data } = await axios.get('/new-dashboard/analytics', { params: locationParams() });
        tripsPerDay.value = data.trips_per_day || { labels: [], values: [] };
        tripsSeries.value = [{ name: t('today_trips'), data: tripsPerDay.value.values || [] }];
        tripsChartOptions.value = {
          chart: { type: 'area', height: 280, toolbar: { show: false } },
          dataLabels: { enabled: false },
          stroke: { curve: 'smooth', width: 2 },
          xaxis: { categories: tripsPerDay.value.labels },
          yaxis: { min: 0, tickAmount: 5 },
          colors: getChartColorsArray('["--vz-primary"]'),
          fill: { type: 'gradient', opacity: 0.2 },
        };
        revenuePerZone.value = data.revenue_per_zone || { labels: [], values: [] };
        revenueChartOptions.value = {
          chart: { type: 'bar', height: 280, toolbar: { show: false } },
          plotOptions: { bar: { horizontal: true, columnWidth: '55%', borderRadius: 4 } },
          dataLabels: {
            enabled: true,
            formatter: (v) => (data.currency_symbol ? data.currency_symbol + Number(v).toFixed(0) : Number(v).toFixed(0)),
          },
          xaxis: { categories: revenuePerZone.value.labels },
          colors: getChartColorsArray('["--vz-success"]'),
        };
        cancellationReasons.value = data.cancellation_reasons || { labels: [], values: [] };
        cancellationReasonsChartOptions.value = {
          chart: { type: 'donut', height: 280 },
          labels: cancellationReasons.value.labels,
          plotOptions: { pie: { donut: { size: '70%' } } },
          legend: { position: 'bottom' },
          colors: getChartColorsArray('["--vz-danger", "--vz-warning", "--vz-info", "--vz-secondary"]'),
        };
      } catch (err) {
        console.error('New analytics fetch error', err);
      }
    };

    const fetchDashboardData = async () => {
      try {
        const response = await axios.get('/dashboard/data', { params: locationParams() });
        totalDrivers.value = response.data.totalDrivers;
        totalUsers.value = response.data.totalUsers;
        currencySymbol.value = response.data.currencySymbol;
      } catch (error) {
        console.error(t('error_fetching_today_earnings'), error);
      }
    };

    const generateChartOptions = (type) => ({
      labels: [t('completed'), t('cancelled'), t('scheduled')],
      chart: { type: 'donut', height: 219 },
      plotOptions: {
        pie: { size: 100, donut: { size: '75%' } },
      },
      dataLabels: { enabled: false },
      legend: { show: false },
      stroke: { width: 0 },
      colors: getChartColorsArray(
        type === 'today'
          ? '["--vz-primary", "--vz-warning", "--vz-info"]'
          : '["--vz-secondary", "--vz-danger", "--vz-success"]'
      ),
    });

    const fetchTodayEarnings = async () => {
      try {
        const response = await axios.get('/dashboard/today-earnings', { params: locationParams() });
        todayTripCounts.value = {
          completed: Number(response.data.today.completed),
          cancelled: Number(response.data.today.cancelled),
          scheduled: Number(response.data.today.scheduled),
        };
        overallTripCounts.value = {
          completed: Number(response.data.overall.completed),
          cancelled: Number(response.data.overall.cancelled),
          scheduled: Number(response.data.overall.scheduled),
        };
        series.value = [
          todayTripCounts.value.completed,
          todayTripCounts.value.cancelled,
          todayTripCounts.value.scheduled,
        ];
        todayEarnings.value = response.data.today.earnings;
        chartOptions.value = generateChartOptions('today');
        seriesOverallTrip.value = [
          overallTripCounts.value.completed,
          overallTripCounts.value.cancelled,
          overallTripCounts.value.scheduled,
        ];
        overallEarnings.value = response.data.overall.earnings;
        chartOptionsOverallTrip.value = generateChartOptions('overall');
      } catch (error) {
        console.error(t('error_fetching_today_earnings'), error);
      }
    };

    const sos_update = async (sos) => {
      try {
        const response = await axios.get(`rides-request/detail/${sos.req_id}`);
        if (response.status === 200) {
          const trip = response.data.request;
          const isFood = !!response.data.is_food || trip?.transport_type === 'food';
          const foodOrderId = response.data.food_order_id || trip?.food_order_id;
          const sosData = {
            isUser: !!sos.is_user,
            isDriver: !!sos.is_driver,
            userName: trip.userDetail?.data?.name,
            driverName: trip.driverDetail?.data?.name,
            request_id: sos.req_id,
            date: response.data.current_time,
            isFood,
            food_order_id: foodOrderId,
            transport_type: response.data.transport_type || trip?.transport_type,
          };
          const existingIndex = sosRequests.value.findIndex(
            (request) => request.request_id === sosData.request_id
          );
          if (existingIndex === -1) {
            sosRequests.value.push(sosData);
          } else {
            sosRequests.value[existingIndex] = sosData;
          }
          playAudioOnce();
          Swal.fire({
            title: isFood ? t('notified_sos') + ' (Food)' : t('notified_sos'),
            text: t('sos_has_been_notified_proceed_to_details'),
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#34c38f',
            cancelButtonColor: '#f46a6a',
            confirmButtonText: t('check'),
            cancelButtonText: t('cancel'),
          }).then(async (result) => {
            if (result.isConfirmed) {
              if (isFood && foodOrderId) {
                router.get('/food-delivery/admin/orders/view/' + foodOrderId);
              } else {
                router.get('/rides-request/view/' + sos.req_id);
              }
            }
          });
        }
      } catch (error) {
        console.error(error);
      }
    };

    const fetchOverallEarnings = async () => {
      try {
        const response = await axios.get('/dashboard/overall-earnings', { params: locationParams() });
        overall.value = [{ name: t('overall_earnings'), data: response.data.earnings.values }];
        overallChartOptions.value = {
          chart: { height: 320, type: 'area', toolbar: { show: false } },
          dataLabels: { enabled: false },
          stroke: { curve: 'smooth', width: 3 },
          xaxis: { categories: response.data.earnings.months },
          yaxis: {
            labels: { formatter: (value) => value.toFixed(1) },
            tickAmount: 5,
            min: 0,
            max: Math.max(...response.data.earnings.values, 1) * 1.1,
          },
          colors: getChartColorsArray('["--vz-success"]'),
          fill: { opacity: 0.15, type: 'solid' },
        };
      } catch (error) {
        console.error(t('error_fetching_overall_earnings'), error);
      }
    };

    const fetchCancellationData = async () => {
      try {
        const response = await axios.get('/dashboard/cancel-chart', { params: locationParams() });
        cancelledtrips.value = response.data.data;
        cancellation.value = [
          { name: t('cancelled_due_to_no_drivers'), type: 'bar', data: response.data.a },
          { name: t('cancelled_by_users'), type: 'bar', data: response.data.u },
          { name: t('cancelled_by_drivers'), type: 'bar', data: response.data.d },
        ];
        cancelChartOptions.value = {
          chart: { height: 350, type: 'line', toolbar: { show: false } },
          stroke: { curve: 'smooth', dashArray: [0, 0, 0], width: [0, 0, 0] },
          fill: { opacity: [1, 1, 1] },
          xaxis: { categories: response.data.y },
          legend: { show: true, horizontalAlign: 'center' },
          plotOptions: { bar: { columnWidth: '30%', barHeight: '70%' } },
          colors: getChartColorsArray('["--vz-primary", "--vz-warning", "--vz-success"]'),
          tooltip: {
            shared: true,
            y: {
              formatter: (y) => (typeof y !== 'undefined' ? y.toFixed(0) : y),
            },
          },
        };
      } catch (error) {
        console.error(t('error_fetching_cancellation_data'), error);
      }
    };

    const fetchDriverStatus = async () => {
      try {
        const { data } = await axios.get('/dashboard/driver-status', { params: locationParams() });
        driverStatus.value = data;
      } catch (error) {
        console.error(error);
      }
    };

    const fetchTripStatusCounts = async () => {
      try {
        const { data } = await axios.get('/dashboard/trip-status-counts', { params: locationParams() });
        tripStatusCounts.value = data;
      } catch (error) {
        console.error(error);
      }
    };

    const fetchRecentTrips = async () => {
      try {
        const { data } = await axios.get('/dashboard/recent-trips', { params: locationParams() });
        recentTrips.value = data.trips || [];
      } catch (error) {
        console.error(error);
      }
    };

    const fetchRecentActivity = async () => {
      try {
        const { data } = await axios.get('/dashboard/recent-activity', { params: locationParams() });
        recentActivity.value = data.activities || [];
      } catch (error) {
        console.error(error);
      }
    };

    const fetchAgentEarnings = async () => {
      try {
        const response = await axios.get('/dashboard/agent-earnings', { params: locationParams() });
        agentEarnings.value = response.data.earnings;
        agentOverall.value = [{ name: t('agent_earnings'), data: response.data.earnings.values }];
        agentEarningsChartOptions.value = {
          chart: { height: 320, type: 'area', toolbar: { show: false } },
          dataLabels: { enabled: false },
          stroke: { curve: 'smooth', width: 3 },
          xaxis: { categories: response.data.earnings.months },
          yaxis: {
            labels: { formatter: (value) => value.toFixed(1) },
            tickAmount: 5,
            min: 0,
            max: Math.max(...response.data.earnings.values, 1) * 1.1,
          },
          colors: getChartColorsArray('["--vz-success"]'),
          fill: { opacity: 0.15, type: 'solid' },
        };
      } catch (error) {
        console.error(t('error_fetching_agent_earnings'), error);
      }
    };

    const fetchFranchiseEarnings = async () => {
      try {
        const response = await axios.get('/dashboard/franchise-earnings', { params: locationParams() });
        franchiseEarnings.value = response.data.earnings;
        franchiseOverall.value = [{ name: t('franchise_earnings'), data: response.data.earnings.values }];
        franchiseEarningsChartOptions.value = {
          chart: { height: 320, type: 'area', toolbar: { show: false } },
          dataLabels: { enabled: false },
          stroke: { curve: 'smooth', width: 3 },
          xaxis: { categories: response.data.earnings.months },
          yaxis: {
            labels: { formatter: (value) => value.toFixed(1) },
            tickAmount: 5,
            min: 0,
            max: Math.max(...response.data.earnings.values, 1) * 1.1,
          },
          colors: getChartColorsArray('["--vz-success"]'),
          fill: { opacity: 0.15, type: 'solid' },
        };
      } catch (error) {
        console.error(t('error_fetching_agent_earnings'), error);
      }
    };

    const fetchAllData = async () => {
      loading.value = true;
      try {
        await Promise.all([
          fetchDashboardData(),
          fetchTodayEarnings(),
          fetchOverallEarnings(),
          fetchCancellationData(),
          fetchAgentEarnings(),
          fetchFranchiseEarnings(),
          fetchNewAnalytics(),
          fetchDriverStatus(),
          fetchTripStatusCounts(),
          fetchRecentTrips(),
          fetchRecentActivity(),
        ]);
      } finally {
        loading.value = false;
      }
    };

    onMounted(async () => {
      try {
        let shouldProcessSosChildAdded = false;
        setTimeout(() => {
          shouldProcessSosChildAdded = true;
        }, 4000);
        await fetchAllData();
        const firebaseConfig = props.firebaseConfig;
        if (!firebase.apps.length) {
          firebase.initializeApp(firebaseConfig);
        }
        const sosRef = firebase.database().ref('SOS');
        sosRef.on('child_changed', async (snapshot) => {
          if (shouldProcessSosChildAdded) {
            await sos_update(snapshot.val());
          }
        });
        sosRef.on('child_added', async (snapshot) => {
          if (shouldProcessSosChildAdded) {
            await sos_update(snapshot.val());
          }
        });
      } catch (error) {
        console.error(error);
      }
    });

    watch(() => selectedLocation.value, (value) => {
      if (value) {
        fetchAllData();
      }
    });

    return {
      loading,
      series,
      chartOptions,
      overall,
      sosRequests,
      overallChartOptions,
      cancellation,
      cancelChartOptions,
      seriesOverallTrip,
      chartOptionsOverallTrip,
      todayEarnings,
      overallEarnings,
      todayTripCounts,
      overallTripCounts,
      totalDrivers,
      totalUsers,
      cancelledtrips,
      currencySymbol,
      agentEarningsChartOptions,
      agentEarnings,
      agentOverall,
      franchiseEarningsChartOptions,
      franchiseEarnings,
      franchiseOverall,
      tripsPerDay,
      tripsChartOptions,
      tripsSeries,
      revenuePerZone,
      revenueChartOptions,
      cancellationReasons,
      cancellationReasonsChartOptions,
      driverStatus,
      tripStatusCounts,
      recentTrips,
      recentActivity,
      adminTimezone,
      money,
      statusBadgeClass,
      activityDotClass,
      formatAdminDateTime,
    };
  },
};
</script>

<template>
  <Layout>
    <Warning />
    <PageHeader :title="$t('dashboard')" :pageTitle="$t('dashboard')" />

    <div class="dash">
      <!-- Primary KPIs -->
      <BRow class="g-3 mb-3">
        <BCol xl="3" md="6" v-for="(kpi, idx) in [
          { label: $t('users_registered'), value: totalUsers, icon: 'ri-user-line', tone: 'primary', href: '/users', perm: 'view-users' },
          { label: $t('drivers_registered'), value: totalDrivers.total, icon: 'ri-steering-2-line', tone: 'success' },
          { label: $t('approved_drivers'), value: totalDrivers.approved, icon: 'ri-checkbox-circle-line', tone: 'info', href: '/approved-drivers', perm: 'view-approved-drivers', meta: totalDrivers.approve_percentage + '%' },
          { label: $t('drivers_approval_waiting'), value: totalDrivers.declined, icon: 'ri-time-line', tone: 'warning', href: '/pending-drivers', perm: 'view-approval-pending-drivers', meta: totalDrivers.decline_percentage + '%' },
        ]" :key="'kpi-'+idx">
          <div class="dash-kpi" :class="'dash-kpi--' + kpi.tone">
            <div class="dash-kpi__body">
              <p class="dash-kpi__label">{{ kpi.label }}</p>
              <div class="dash-kpi__value-row">
                <h3 class="dash-kpi__value">
                  <span v-if="loading" class="dash-skeleton dash-skeleton--num"></span>
                  <template v-else>{{ kpi.value }}</template>
                </h3>
                <span v-if="kpi.meta && !loading" class="dash-kpi__meta">{{ kpi.meta }}</span>
              </div>
              <Link
                v-if="kpi.href && permissions.includes(kpi.perm)"
                :href="kpi.href"
                class="dash-kpi__link"
              >{{ $t('view_all') }}</Link>
            </div>
            <div class="dash-kpi__icon">
              <i :class="kpi.icon"></i>
            </div>
          </div>
        </BCol>
      </BRow>

      <!-- Today trips / revenue + driver live status -->
      <BRow class="g-3 mb-3">
        <BCol xl="3" md="6">
          <div class="dash-kpi dash-kpi--primary">
            <div class="dash-kpi__body">
              <p class="dash-kpi__label">{{ $t('today_trips') }}</p>
              <h3 class="dash-kpi__value">
                <span v-if="loading" class="dash-skeleton dash-skeleton--num"></span>
                <template v-else>{{ todayTripCounts.completed + todayTripCounts.cancelled + todayTripCounts.scheduled }}</template>
              </h3>
              <p class="dash-kpi__sub" v-if="!loading">
                {{ todayTripCounts.completed }} {{ $t('completed') }} · {{ todayTripCounts.cancelled }} {{ $t('cancelled') }}
              </p>
            </div>
            <div class="dash-kpi__icon"><i class="ri-route-line"></i></div>
          </div>
        </BCol>
        <BCol xl="3" md="6">
          <div class="dash-kpi dash-kpi--success">
            <div class="dash-kpi__body">
              <p class="dash-kpi__label">{{ $t('today_earnings') }}</p>
              <h3 class="dash-kpi__value">
                <span v-if="loading" class="dash-skeleton dash-skeleton--num"></span>
                <template v-else>{{ currencySymbol }}{{ money(todayEarnings.total) }}</template>
              </h3>
            </div>
            <div class="dash-kpi__icon"><i class="ri-money-dollar-circle-line"></i></div>
          </div>
        </BCol>
        <BCol xl="3" md="6">
          <div class="dash-kpi dash-kpi--info">
            <div class="dash-kpi__body">
              <p class="dash-kpi__label">Online</p>
              <h3 class="dash-kpi__value">
                <span v-if="loading" class="dash-skeleton dash-skeleton--num"></span>
                <template v-else>{{ driverStatus.online }}</template>
              </h3>
              <p class="dash-kpi__sub" v-if="!loading">{{ driverStatus.available }} available · {{ driverStatus.busy }} busy</p>
            </div>
            <div class="dash-kpi__icon"><i class="ri-signal-wifi-line"></i></div>
          </div>
        </BCol>
        <BCol xl="3" md="6">
          <div class="dash-kpi dash-kpi--muted">
            <div class="dash-kpi__body">
              <p class="dash-kpi__label">Offline</p>
              <h3 class="dash-kpi__value">
                <span v-if="loading" class="dash-skeleton dash-skeleton--num"></span>
                <template v-else>{{ driverStatus.offline }}</template>
              </h3>
            </div>
            <div class="dash-kpi__icon"><i class="ri-signal-wifi-off-line"></i></div>
          </div>
        </BCol>
      </BRow>

      <!-- Trip status strip -->
      <div class="dash-panel mb-3">
        <div class="dash-panel__header">
          <h5 class="dash-panel__title">{{ $t('today_trips') }} — status</h5>
        </div>
        <div class="dash-status-strip">
          <div
            v-for="item in [
              { key: 'requested', label: 'Requested' },
              { key: 'accepted', label: 'Accepted' },
              { key: 'arrived', label: 'Arrived' },
              { key: 'started', label: 'Started' },
              { key: 'completed', label: $t('completed') },
              { key: 'cancelled', label: $t('cancelled') },
              { key: 'scheduled', label: $t('scheduled') },
            ]"
            :key="item.key"
            class="dash-status-strip__item"
          >
            <span class="dash-status-strip__value">
              <span v-if="loading" class="dash-skeleton dash-skeleton--sm"></span>
              <template v-else>{{ tripStatusCounts[item.key] }}</template>
            </span>
            <span class="dash-status-strip__label">{{ item.label }}</span>
          </div>
        </div>
      </div>

      <!-- Charts: trips/day + revenue/zone -->
      <BRow class="g-3 mb-3">
        <BCol xl="7">
          <div class="dash-panel h-100">
            <div class="dash-panel__header">
              <h5 class="dash-panel__title">{{ $t('trips_per_day') }}</h5>
            </div>
            <div class="dash-panel__body">
              <apexchart
                v-if="tripsPerDay.values && tripsPerDay.values.length"
                class="apex-charts"
                dir="ltr"
                height="280"
                type="area"
                :options="tripsChartOptions"
                :series="tripsSeries"
              />
              <p v-else class="text-muted mb-0">{{ $t('no_data_found') }}</p>
            </div>
          </div>
        </BCol>
        <BCol xl="5">
          <div class="dash-panel h-100">
            <div class="dash-panel__header">
              <h5 class="dash-panel__title">{{ $t('revenue_per_zone') }}</h5>
            </div>
            <div class="dash-panel__body">
              <apexchart
                v-if="revenuePerZone.values && revenuePerZone.values.length"
                class="apex-charts"
                dir="ltr"
                height="280"
                type="bar"
                :options="revenueChartOptions"
                :series="[{ name: $t('overall_earnings'), data: revenuePerZone.values }]"
              />
              <p v-else class="text-muted mb-0">{{ $t('no_data_found') }}</p>
            </div>
          </div>
        </BCol>
      </BRow>

      <!-- Today / Overall trip donuts -->
      <BRow class="g-3 mb-3">
        <BCol xl="6">
          <div class="dash-panel h-100">
            <div class="dash-panel__header">
              <h5 class="dash-panel__title">{{ $t('today_trips') }}</h5>
            </div>
            <div class="dash-panel__body">
              <apexchart class="apex-charts" dir="ltr" height="219" :series="series" :options="chartOptions" />
              <div class="dash-legend">
                <div class="dash-legend__item">
                  <i class="ri-stop-fill text-primary"></i>
                  <span>{{ $t('completed_rides') }}</span>
                  <strong>{{ todayTripCounts.completed }}</strong>
                </div>
                <div class="dash-legend__item">
                  <i class="ri-stop-fill text-warning"></i>
                  <span>{{ $t('cancelled_rides') }}</span>
                  <strong>{{ todayTripCounts.cancelled }}</strong>
                </div>
                <div class="dash-legend__item">
                  <i class="ri-stop-fill text-info"></i>
                  <span>{{ $t('scheduled_rides') }}</span>
                  <strong>{{ todayTripCounts.scheduled }}</strong>
                </div>
              </div>
            </div>
          </div>
        </BCol>
        <BCol xl="6">
          <div class="dash-panel h-100">
            <div class="dash-panel__header">
              <h5 class="dash-panel__title">{{ $t('overall_trips') }}</h5>
            </div>
            <div class="dash-panel__body">
              <apexchart class="apex-charts" dir="ltr" height="219" :series="seriesOverallTrip" :options="chartOptionsOverallTrip" />
              <div class="dash-legend">
                <div class="dash-legend__item">
                  <i class="ri-stop-fill text-secondary"></i>
                  <span>{{ $t('completed_rides') }}</span>
                  <strong>{{ overallTripCounts.completed }}</strong>
                </div>
                <div class="dash-legend__item">
                  <i class="ri-stop-fill text-danger"></i>
                  <span>{{ $t('cancelled_rides') }}</span>
                  <strong>{{ overallTripCounts.cancelled }}</strong>
                </div>
                <div class="dash-legend__item">
                  <i class="ri-stop-fill text-success"></i>
                  <span>{{ $t('scheduled_rides') }}</span>
                  <strong>{{ overallTripCounts.scheduled }}</strong>
                </div>
              </div>
            </div>
          </div>
        </BCol>
      </BRow>

      <!-- Today earnings cards -->
      <BRow class="g-3 mb-3">
        <BCol
          v-for="(item, idx) in [
            { label: $t('today_earnings'), value: todayEarnings.total, tone: 'info' },
            { label: $t('by_cash'), value: todayEarnings.cash, tone: 'success' },
            { label: $t('by_wallet'), value: todayEarnings.wallet, tone: 'warning' },
            { label: $t('by_card'), value: todayEarnings.card, tone: 'danger' },
            { label: $t('admin_commission'), value: todayEarnings.admin_commision, tone: 'primary' },
            { label: $t('drivers_earnings'), value: todayEarnings.driver_commision, tone: 'muted' },
          ]"
          :key="'te-'+idx"
          xl="2"
          md="4"
          sm="6"
        >
          <div class="dash-earn" :class="'dash-earn--' + item.tone">
            <p class="dash-earn__label">{{ item.label }}</p>
            <h4 class="dash-earn__value">{{ currencySymbol }}{{ money(item.value) }}</h4>
          </div>
        </BCol>
      </BRow>

      <!-- Overall earnings -->
      <BRow class="g-3 mb-3">
        <BCol xl="7">
          <div class="dash-panel h-100">
            <div class="dash-panel__header">
              <h5 class="dash-panel__title">{{ $t('overall_earnings') }}</h5>
            </div>
            <div class="dash-panel__body">
              <apexchart class="apex-charts" height="320" dir="ltr" :series="overall" :options="overallChartOptions" />
            </div>
          </div>
        </BCol>
        <BCol xl="5">
          <BRow class="g-3">
            <BCol
              v-for="(item, idx) in [
                { label: $t('overall_earnings'), value: overallEarnings.total },
                { label: $t('by_cash'), value: overallEarnings.cash },
                { label: $t('by_wallet'), value: overallEarnings.wallet },
                { label: $t('by_card'), value: overallEarnings.card },
                { label: $t('admin_commission'), value: overallEarnings.admin_commision },
                { label: $t('drivers_earnings'), value: overallEarnings.driver_commision },
              ]"
              :key="'oe-'+idx"
              md="6"
            >
              <div class="dash-earn">
                <p class="dash-earn__label">{{ item.label }}</p>
                <h4 class="dash-earn__value">{{ currencySymbol }}{{ money(item.value) }}</h4>
              </div>
            </BCol>
          </BRow>
        </BCol>
      </BRow>

      <!-- Cancellation chart + KPIs + reasons -->
      <BRow class="g-3 mb-3">
        <BCol xl="6">
          <div class="dash-panel h-100">
            <div class="dash-panel__header">
              <h5 class="dash-panel__title">{{ $t('cancellation_chart') }}</h5>
            </div>
            <div class="dash-panel__body">
              <apexchart class="apex-charts" height="320" dir="ltr" :series="cancellation" :options="cancelChartOptions" />
            </div>
          </div>
        </BCol>
        <BCol xl="3">
          <BRow class="g-3">
            <BCol cols="12" v-for="(item, idx) in [
              { label: $t('total_request_cancelled'), value: cancelledtrips.total_cancelled },
              { label: $t('cancelled_due_to_no_drivers'), value: cancelledtrips.auto_cancelled },
              { label: $t('cancelled_by_users'), value: cancelledtrips.user_cancelled },
              { label: $t('cancelled_by_drivers'), value: cancelledtrips.driver_cancelled },
              { label: $t('dispatcher_cancelled'), value: cancelledtrips.dispatcher_cancelled },
            ]" :key="'cc-'+idx">
              <div class="dash-earn">
                <p class="dash-earn__label">{{ item.label }}</p>
                <h4 class="dash-earn__value">{{ item.value || 0 }}</h4>
              </div>
            </BCol>
          </BRow>
        </BCol>
        <BCol xl="3">
          <div class="dash-panel h-100">
            <div class="dash-panel__header">
              <h5 class="dash-panel__title">{{ $t('cancellation_reasons') }}</h5>
            </div>
            <div class="dash-panel__body">
              <apexchart
                v-if="cancellationReasons.values && cancellationReasons.values.some(v => v > 0)"
                class="apex-charts"
                dir="ltr"
                height="280"
                type="donut"
                :options="cancellationReasonsChartOptions"
                :series="cancellationReasons.values"
              />
              <p v-else class="text-muted mb-0">{{ $t('no_data_found') }}</p>
            </div>
          </div>
        </BCol>
      </BRow>

      <!-- Recent trips + activity -->
      <BRow class="g-3 mb-3">
        <BCol xl="8">
          <div class="dash-panel">
            <div class="dash-panel__header">
              <h5 class="dash-panel__title">Recent trips</h5>
            </div>
            <div class="dash-panel__body p-0">
              <div class="table-responsive">
                <table class="table dash-table mb-0">
                  <thead>
                    <tr>
                      <th>Trip</th>
                      <th>{{ $t('user_name') }}</th>
                      <th>{{ $t('driver_name') }}</th>
                      <th>Pickup / Drop</th>
                      <th>Status</th>
                      <th>Fare</th>
                      <th>{{ $t('date') }}</th>
                    </tr>
                  </thead>
                  <tbody v-if="recentTrips.length">
                    <tr v-for="trip in recentTrips" :key="trip.id">
                      <td>
                        <Link :href="`/rides-request/view/${trip.id}`" class="dash-table__link">
                          {{ trip.request_number || trip.id }}
                        </Link>
                        <div class="dash-table__muted">{{ trip.ride_type || trip.transport_type || '—' }}</div>
                      </td>
                      <td>{{ trip.customer_name || '—' }}</td>
                      <td>{{ trip.driver_name || '—' }}</td>
                      <td class="dash-table__addr">
                        <div>{{ trip.pickup || '—' }}</div>
                        <div class="dash-table__muted">{{ trip.drop || '—' }}</div>
                      </td>
                      <td>
                        <span :class="statusBadgeClass(trip.status)">{{ trip.status }}</span>
                      </td>
                      <td>
                        <template v-if="trip.fare != null">
                          {{ trip.currency_symbol || currencySymbol }}{{ money(trip.fare) }}
                        </template>
                        <template v-else>—</template>
                      </td>
                      <td>{{ trip.requested_at || '—' }}</td>
                    </tr>
                  </tbody>
                  <tbody v-else>
                    <tr>
                      <td colspan="7" class="text-center py-4 text-muted">{{ $t('no_data_found') }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </BCol>
        <BCol xl="4">
          <div class="dash-panel h-100">
            <div class="dash-panel__header">
              <h5 class="dash-panel__title">Recent trip activity</h5>
            </div>
            <div class="dash-panel__body">
              <ul v-if="recentActivity.length" class="dash-timeline">
                <li v-for="(item, idx) in recentActivity" :key="idx" class="dash-timeline__item">
                  <span class="dash-timeline__dot" :class="activityDotClass(item.event)"></span>
                  <div>
                    <p class="dash-timeline__msg">
                      <Link :href="`/rides-request/view/${item.request_id}`">{{ item.request_number }}</Link>
                      {{ item.event }}
                    </p>
                    <span class="dash-timeline__time">{{ item.at }}</span>
                  </div>
                </li>
              </ul>
              <p v-else class="text-muted mb-0">{{ $t('no_data_found') }}</p>
            </div>
          </div>
        </BCol>
      </BRow>

      <!-- SOS -->
      <div class="dash-panel mb-3">
        <div class="dash-panel__header">
          <h5 class="dash-panel__title">{{ $t('notified_sos') }}</h5>
        </div>
        <div class="dash-panel__body p-0">
          <div v-if="sosRequests.length" class="table-responsive">
            <table class="table dash-table mb-0">
              <thead>
                <tr>
                  <th>{{ $t('date') }}</th>
                  <th>{{ $t('user_name') }}</th>
                  <th>{{ $t('driver_name') }}</th>
                  <th>{{ $t('user_type') }}</th>
                  <th>{{ $t('action') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(result, index) in sosRequests" :key="index">
                  <td>{{ result.date }}</td>
                  <td>{{ result.userName || '—' }}</td>
                  <td>{{ result.driverName || '—' }}</td>
                  <td>
                    <span :class="result.isUser ? 'dash-badge dash-badge--info' : 'dash-badge dash-badge--warning'">
                      {{ result.isUser ? $t('user') : $t('driver') }}
                    </span>
                    <span v-if="result.isFood" class="dash-badge dash-badge--success ms-1">Food</span>
                  </td>
                  <td>
                    <Link
                      class="dash-table__link"
                      :href="result.isFood && result.food_order_id
                        ? `/food-delivery/admin/orders/view/${result.food_order_id}`
                        : `/rides-request/view/${result.request_id}`"
                    >
                      {{ $t('view') }}
                    </Link>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-else class="dash-empty">
            <i class="ri-alarm-warning-line"></i>
            <p>{{ $t('no_data_found') }}</p>
          </div>
        </div>
      </div>

      <!-- Agent earnings -->
      <BRow v-if="agent_addons == 1" class="g-3 mb-3">
        <BCol xl="7">
          <div class="dash-panel">
            <div class="dash-panel__header">
              <h5 class="dash-panel__title">{{ $t('agents_earnings') }}</h5>
            </div>
            <div class="dash-panel__body">
              <apexchart class="apex-charts" height="320" dir="ltr" :series="agentOverall" :options="agentEarningsChartOptions" />
            </div>
          </div>
        </BCol>
        <BCol xl="5">
          <BRow class="g-3">
            <BCol md="12">
              <div class="dash-earn">
                <p class="dash-earn__label">{{ $t('agent_overall_earnings') }}</p>
                <h4 class="dash-earn__value">{{ currencySymbol }}{{ agentEarnings.agent_overall_earnngs?.total ?? '0.00' }}</h4>
              </div>
            </BCol>
            <BCol md="12">
              <div class="dash-earn">
                <p class="dash-earn__label">{{ $t('agent_today_earnings') }}</p>
                <h4 class="dash-earn__value">{{ currencySymbol }}{{ agentEarnings.agent_today_earnings?.total ?? '0.00' }}</h4>
              </div>
            </BCol>
          </BRow>
        </BCol>
      </BRow>

      <!-- Franchise earnings -->
      <BRow v-if="franchise_addons == 1" class="g-3 mb-3">
        <BCol xl="7">
          <div class="dash-panel">
            <div class="dash-panel__header">
              <h5 class="dash-panel__title">{{ $t('franchise_owner_earnings') }}</h5>
            </div>
            <div class="dash-panel__body">
              <apexchart class="apex-charts" height="320" dir="ltr" :series="franchiseOverall" :options="franchiseEarningsChartOptions" />
            </div>
          </div>
        </BCol>
        <BCol xl="5">
          <BRow class="g-3">
            <BCol md="12">
              <div class="dash-earn">
                <p class="dash-earn__label">{{ $t('franchise_overall_earnings') }}</p>
                <h4 class="dash-earn__value">{{ currencySymbol }}{{ franchiseEarnings.franchise_overall_earnngs?.total ?? '0.00' }}</h4>
              </div>
            </BCol>
            <BCol md="12">
              <div class="dash-earn">
                <p class="dash-earn__label">{{ $t('franchise_today_earnings') }}</p>
                <h4 class="dash-earn__value">{{ currencySymbol }}{{ franchiseEarnings.franchise_today_earnings?.total ?? '0.00' }}</h4>
              </div>
            </BCol>
          </BRow>
        </BCol>
      </BRow>
    </div>
  </Layout>
</template>

<style scoped>
.dash-kpi {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  padding: 18px 18px 16px;
  background: var(--admin-surface, #fff);
  border: 1px solid var(--admin-border, rgba(15, 23, 42, 0.08));
  border-radius: var(--admin-radius-lg, 14px);
  box-shadow: var(--admin-shadow-sm, 0 1px 2px rgba(15, 23, 42, 0.05));
  transition: box-shadow var(--admin-transition-base, 200ms ease), transform var(--admin-transition-fast, 150ms ease);
  height: 100%;
  min-height: 118px;
}
.dash-kpi:hover {
  box-shadow: var(--admin-shadow-md, 0 4px 16px rgba(15, 23, 42, 0.06));
  transform: translateY(-1px);
}
.dash-kpi__label {
  margin: 0 0 8px;
  font-size: 12px;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--admin-text-muted, #64748b);
}
.dash-kpi__value {
  margin: 0;
  font-size: 1.75rem;
  font-weight: 650;
  letter-spacing: -0.03em;
  color: var(--admin-text, #0f172a);
  font-variant-numeric: tabular-nums;
}
.dash-kpi__value-row {
  display: flex;
  align-items: baseline;
  gap: 8px;
}
.dash-kpi__meta {
  font-size: 12px;
  font-weight: 600;
  color: var(--admin-text-muted, #64748b);
}
.dash-kpi__sub {
  margin: 6px 0 0;
  font-size: 12px;
  color: var(--admin-text-muted, #64748b);
}
.dash-kpi__link {
  display: inline-block;
  margin-top: 8px;
  font-size: 12px;
  font-weight: 600;
  color: var(--admin-primary, #3b4b7a);
  text-decoration: none;
}
.dash-kpi__icon {
  width: 44px;
  height: 44px;
  border-radius: 12px;
  display: grid;
  place-items: center;
  flex-shrink: 0;
  font-size: 1.25rem;
  background: var(--admin-primary-subtle, rgba(59, 75, 122, 0.1));
  color: var(--admin-primary, #3b4b7a);
}
.dash-kpi--success .dash-kpi__icon { background: var(--admin-success-subtle); color: var(--admin-success); }
.dash-kpi--info .dash-kpi__icon { background: var(--admin-info-subtle); color: var(--admin-info); }
.dash-kpi--warning .dash-kpi__icon { background: var(--admin-warning-subtle); color: var(--admin-warning); }
.dash-kpi--muted .dash-kpi__icon { background: rgba(100, 116, 139, 0.12); color: #64748b; }

.dash-panel {
  background: var(--admin-surface, #fff);
  border: 1px solid var(--admin-border, rgba(15, 23, 42, 0.08));
  border-radius: var(--admin-radius-lg, 14px);
  box-shadow: var(--admin-shadow-sm);
  overflow: hidden;
}
.dash-panel__header {
  padding: 14px 18px;
  border-bottom: 1px solid var(--admin-border, rgba(15, 23, 42, 0.08));
}
.dash-panel__title {
  margin: 0;
  font-size: 0.95rem;
  font-weight: 600;
  color: var(--admin-text, #0f172a);
}
.dash-panel__body {
  padding: 16px 18px 18px;
}

.dash-status-strip {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
  gap: 8px;
  padding: 14px 16px 16px;
}
@media (max-width: 991.98px) {
  .dash-status-strip { grid-template-columns: repeat(4, minmax(0, 1fr)); }
}
@media (max-width: 575.98px) {
  .dash-status-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
.dash-status-strip__item {
  text-align: center;
  padding: 10px 8px;
  border-radius: 12px;
  background: var(--admin-bg, #f7f8fa);
}
.dash-status-strip__value {
  display: block;
  font-size: 1.25rem;
  font-weight: 650;
  font-variant-numeric: tabular-nums;
  color: var(--admin-text);
}
.dash-status-strip__label {
  display: block;
  margin-top: 2px;
  font-size: 11px;
  font-weight: 600;
  color: var(--admin-text-muted);
  text-transform: uppercase;
  letter-spacing: 0.03em;
}

.dash-legend {
  display: grid;
  gap: 8px;
  margin-top: 12px;
}
.dash-legend__item {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 13px;
  color: var(--admin-text);
}
.dash-legend__item span { flex: 1; }
.dash-legend__item strong {
  font-variant-numeric: tabular-nums;
}

.dash-earn {
  padding: 16px;
  background: var(--admin-surface, #fff);
  border: 1px solid var(--admin-border);
  border-radius: var(--admin-radius-md, 12px);
  box-shadow: var(--admin-shadow-sm);
  height: 100%;
  transition: box-shadow var(--admin-transition-base);
}
.dash-earn:hover { box-shadow: var(--admin-shadow-md); }
.dash-earn__label {
  margin: 0 0 8px;
  font-size: 12px;
  font-weight: 600;
  color: var(--admin-text-muted);
  text-transform: uppercase;
  letter-spacing: 0.03em;
}
.dash-earn__value {
  margin: 0;
  font-size: 1.35rem;
  font-weight: 650;
  font-variant-numeric: tabular-nums;
  letter-spacing: -0.02em;
}

.dash-table {
  --bs-table-bg: transparent;
}
.dash-table thead th {
  font-size: 11px;
  font-weight: 650;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--admin-text-muted);
  background: var(--admin-bg, #f7f8fa);
  border-bottom: 1px solid var(--admin-border);
  padding: 12px 14px;
  white-space: nowrap;
}
.dash-table tbody td {
  padding: 12px 14px;
  vertical-align: middle;
  font-size: 13px;
  border-bottom: 1px solid var(--admin-border);
}
.dash-table tbody tr:hover { background: var(--admin-row-hover, #f8fafc); }
.dash-table__link {
  font-weight: 600;
  color: var(--admin-primary);
  text-decoration: none;
}
.dash-table__muted {
  font-size: 12px;
  color: var(--admin-text-muted);
  margin-top: 2px;
}
.dash-table__addr {
  max-width: 220px;
}

.dash-badge {
  display: inline-flex;
  align-items: center;
  padding: 3px 8px;
  border-radius: 8px;
  font-size: 11px;
  font-weight: 650;
  text-transform: capitalize;
}
.dash-badge--success { background: var(--admin-success-subtle); color: var(--admin-success); }
.dash-badge--danger { background: var(--admin-danger-subtle); color: var(--admin-danger); }
.dash-badge--warning { background: var(--admin-warning-subtle); color: var(--admin-warning); }
.dash-badge--info { background: var(--admin-info-subtle); color: var(--admin-info); }
.dash-badge--primary { background: var(--admin-primary-subtle); color: var(--admin-primary); }
.dash-badge--muted { background: rgba(100, 116, 139, 0.12); color: #64748b; }

.dash-timeline {
  list-style: none;
  margin: 0;
  padding: 0;
  max-height: 420px;
  overflow: auto;
}
.dash-timeline__item {
  display: flex;
  gap: 12px;
  padding: 10px 0;
  border-bottom: 1px solid var(--admin-border);
}
.dash-timeline__item:last-child { border-bottom: 0; }
.dash-timeline__dot {
  width: 10px;
  height: 10px;
  border-radius: 50%;
  margin-top: 5px;
  flex-shrink: 0;
  background: #94a3b8;
}
.dash-timeline__dot--success { background: var(--admin-success); }
.dash-timeline__dot--danger { background: var(--admin-danger); }
.dash-timeline__dot--primary { background: var(--admin-primary); }
.dash-timeline__dot--warning { background: var(--admin-warning); }
.dash-timeline__dot--info { background: var(--admin-info); }
.dash-timeline__dot--muted { background: #94a3b8; }
.dash-timeline__msg {
  margin: 0;
  font-size: 13px;
  color: var(--admin-text);
}
.dash-timeline__msg a {
  font-weight: 600;
  color: var(--admin-primary);
  text-decoration: none;
}
.dash-timeline__time {
  font-size: 12px;
  color: var(--admin-text-muted);
}

.dash-empty {
  text-align: center;
  padding: 40px 16px;
  color: var(--admin-text-muted);
}
.dash-empty i {
  font-size: 2rem;
  display: block;
  margin-bottom: 8px;
}
.dash-empty p { margin: 0; }

.dash-skeleton {
  display: inline-block;
  background: linear-gradient(90deg, #eef1f6 25%, #f7f8fa 50%, #eef1f6 75%);
  background-size: 200% 100%;
  animation: dashShimmer 1.2s infinite;
  border-radius: 6px;
}
.dash-skeleton--num { width: 64px; height: 1.6rem; }
.dash-skeleton--sm { width: 28px; height: 1.1rem; }
@keyframes dashShimmer {
  0% { background-position: 200% 0; }
  100% { background-position: -200% 0; }
}
</style>

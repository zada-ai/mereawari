<script>
import { Link, router } from '@inertiajs/vue3';
import { layoutComputed } from "@/state/helpers";
import simplebar from "simplebar-vue";
import { mapGetters } from 'vuex';

export default {
  components: {
    simplebar,
    Link
  },
  props: ['activeMenu','supportTicket', 'agent_addons','franchise_addons', 'enable_user_document_upload'],
  data() {
    return {
      settings: {
        minScrollbarLength: 60,
      },
     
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
    taxiDeliveryEnabled() {
      // Defaults to true so nothing hides before the shared prop has loaded.
      return this.$page?.props?.taxiDeliveryAddonEnabled !== false;
    },
    whatsappModuleInstalled() {
      return !!this.$page?.props?.whatsappModuleInstalled;
    },
    whatsappAddonEnabled() {
      return !!this.$page?.props?.whatsappAddonEnabled;
    },
    showWhatsAppMenu() {
      if (!this.whatsappModuleInstalled) {
        return false;
      }
      return [
        'whatsapp',
        'whatsapp_configuration',
        'whatsapp_sessions',
        'whatsapp_conversations',
        'whatsapp_message_logs',
        'whatsapp_templates',
        'whatsapp_reports',
        'whatsapp_flow_editor',
      ].some((p) => this.permissions.includes(p));
    },
  },
  mounted() {
    this.initActiveMenu();
    this.onRoutechange();
    if (document.querySelectorAll(".navbar-nav .collapse")) {
      let collapses = document.querySelectorAll(".navbar-nav .collapse");

      collapses.forEach((collapse) => {
        // Hide sibling collapses on `show.bs.collapse`
        collapse.addEventListener("show.bs.collapse", (e) => {
          e.stopPropagation();
          let closestCollapse = collapse.parentElement.closest(".collapse");
          if (closestCollapse) {
            let siblingCollapses =
              closestCollapse.querySelectorAll(".collapse");
            siblingCollapses.forEach((siblingCollapse) => {
              if (siblingCollapse.classList.contains("show")) {
                siblingCollapse.classList.remove("show");
                siblingCollapse.parentElement.firstChild.setAttribute("aria-expanded", "false");
              }
            });
          } else {
            let getSiblings = (elem) => {
              // Setup siblings array and get the first sibling
              let siblings = [];
              let sibling = elem.parentNode.firstChild;
              // Loop through each sibling and push to the array
              while (sibling) {
                if (sibling.nodeType === 1 && sibling !== elem) {
                  siblings.push(sibling);
                }
                sibling = sibling.nextSibling;
              }
              return siblings;
            };
            let siblings = getSiblings(collapse.parentElement);
            siblings.forEach((item) => {
              if (item.childNodes.length > 2) {
                item.firstElementChild.setAttribute("aria-expanded", "false");
                item.firstElementChild.classList.remove("active");
              }
              let ids = item.querySelectorAll("*[id]");
              ids.forEach((item1) => {
                item1.classList.remove("show");
                item1.parentElement.firstChild.setAttribute("aria-expanded", "false");
                item1.parentElement.firstChild.classList.remove("active");
                if (item1.childNodes.length > 2) {
                  let val = item1.querySelectorAll("ul li a");

                  val.forEach((subitem) => {
                    if (subitem.hasAttribute("aria-expanded"))
                      subitem.setAttribute("aria-expanded", "false");
                  });
                }
              });
            });
          }
        });

        // Hide nested collapses on `hide.bs.collapse`
        collapse.addEventListener("hide.bs.collapse", (e) => {
          e.stopPropagation();
          let childCollapses = collapse.querySelectorAll(".collapse");
          childCollapses.forEach((childCollapse) => {
            let childCollapseInstance = childCollapse;
            childCollapseInstance.classList.remove("show");
            childCollapseInstance.parentElement.firstChild.setAttribute("aria-expanded", "false");
          });
        });
      });
    }
  },

  methods: {
    onRoutechange() {
      // this.initActiveMenu();
      setTimeout(() => {
        var currentPath = window.location.pathname;
        if (document.querySelector("#navbar-nav")) {
          let currentPosition = document.querySelector("#navbar-nav").querySelector('[href="' + currentPath + '"]')?.offsetTop;
          if (currentPosition > document.documentElement.clientHeight) {
            document.querySelector("#scrollbar .simplebar-content-wrapper") ? document.querySelector("#scrollbar .simplebar-content-wrapper").scrollTop = currentPosition + 300 : '';
          }
        }
      }, 500);
    },

    isSubMenuActive(submenuPaths) {
      // Check if the current URL starts with any of the submenu paths
      return submenuPaths.some((path) => window.location.pathname.startsWith('/' + path));
    },



  initActiveMenu() {
    const intervalId = setInterval(() => {
      const currentPath = window.location.pathname;
      const menuLinks = document.querySelectorAll(".navbar-nav .nav-link");
      if (menuLinks.length > 0) {
        clearInterval(intervalId); // Stop the interval once menu links are found
        // Iterate over the menu links and apply the "active" class
        menuLinks.forEach(link => {
          const linkHref = link.getAttribute("href");
          if (currentPath.startsWith(linkHref)) {
            link.classList.add("active");
            let parentCollapseDiv = link.closest(".collapse.menu-dropdown");
            if (parentCollapseDiv) {
              parentCollapseDiv.classList.add("show");
              parentCollapseDiv.parentElement.children[0].classList.add("active");
              parentCollapseDiv.parentElement.children[0].setAttribute("aria-expanded", "true");
             let ancestorCollapse = parentCollapseDiv.parentElement.closest(".collapse.menu-dropdown");
              while (ancestorCollapse) {
                ancestorCollapse.classList.add("show");
                const previousSibling = ancestorCollapse.previousElementSibling;
                if (previousSibling) {
                  previousSibling.classList.add("active");
                }
                ancestorCollapse = ancestorCollapse.closest(".collapse.menu-dropdown")?.previousElementSibling;
              }
            }
          }
        });
      }
    }, 100); // Check every 100ms
  }
  },
};
</script>

<template>
  <BContainer fluid>
    <div id="two-column-menu"></div>

    <template v-if="layoutType === 'vertical' || layoutType === 'semibox'">
      <ul class="navbar-nav h-100" id="navbar-nav">
        <div  v-if = "activeMenu === 'Home'" class="menu">
          <li class="menu-title">
            <span data-key="t-home"> {{ $t("home") }}</span>
          </li>

          <li class="nav-item" v-if="permissions.includes('access-dashboard')">
              <Link class="nav-link menu-link" href="/dashboard">
                  <i class=" ri-home-4-line"></i> <span data-key="t-dashboard">{{ $t("dashboard") }}</span>
              </Link>
          </li>
          <!-- <li class="nav-item" v-if="permissions.includes('access-dashboard')">
              <Link class="nav-link menu-link" href="/dashboard-classic">
                  <i class="ri-dashboard-2-line"></i> <span data-key="t-dashboard-classic">{{ $t("classic_dashboard") }}</span>
              </Link>
          </li> -->
          <!-- <li class="nav-item" v-if="permissions.includes('dispartche')">
              <Link class="nav-link menu-link" href="/dispatch">
                  <i class=" ri-taxi-fill"></i> <span data-key="t-dispatch-ride">{{ $t("dispatch-ride") }}</span>
              </Link>
          </li> -->
          <li class="nav-item" v-if="permissions.includes('chat')">
              <Link class="nav-link menu-link" href="/chat">
                  <i class=" bx bx-message-rounded-dots"></i> <span data-key="t-chat">{{ $t("chat") }}</span>
              </Link>
          </li>
          
          <li class="nav-item" v-if="permissions.includes('promotion-management')">
            <a class="nav-link menu-link" href="#promo" data-bs-toggle="collapse" role="button"
              aria-expanded="false" aria-controls="promo">
              <i class="ri-gift-line"></i>
              <span data-key="t-geo">{{ $t("promotion-management") }}</span>
            </a>
            <div class="menu-dropdown collapse" id="promo">
              <ul class="nav nav-sm flex-column">
                <li class="nav-item" v-if="permissions.includes('manage-promo')">
                  <Link class="nav-link" href="/promo-code">
                      {{ $t("promo_code") }}
                  </Link>
                </li>
                
              <li class="nav-item" v-if="permissions.includes('view-notifications')">
                <Link href="/push-notifications" class="nav-link" data-key="t-push">
                  {{ $t("send-notification") }}
                </Link>
              </li>
                <li class="nav-item" v-if="permissions.includes('banner_image')">
                <Link href="/banner-image" class="nav-link" data-key="t-banner-image">
                  {{ $t("banner-image") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('banner_image')">
                <Link class="nav-link" href="/bannerimage" data-key="t-banner-image">
                 {{ $t("app-module-banner-image") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('manage-announcement')">
                <Link href="/promotion/templates" class="nav-link" data-key="t-announcement-image">
                  {{ $t("announcement") }}
                </Link>
              </li>
              </ul>
            </div>
          </li>
          <li class="nav-item" v-if="permissions.includes('price-management')">
            <a class="nav-link menu-link" href="#vehiclemanage" data-bs-toggle="collapse" role="button"
            aria-expanded="false" aria-controls="vehiclemanage" :class="{ 'active': [ '/drivers-levelup','/incentives'].some(path => $page.url.startsWith(path)) }">
              <i class="bx bx-money"></i>
              <span data-key="t-price">{{ $t("price-management") }}</span>
            </a>
            <div class="collapse menu-dropdown" id="vehiclemanage">
              <ul class="nav nav-sm flex-column">
                <li class="nav-item" v-if="permissions.includes('service-location')">
                  <Link class="nav-link" href="/service-locations" data-key="t-service-location">
                      {{ $t("service_location") }}
                  </Link>
                </li>
                <li class="nav-item" v-if="permissions.includes('view-zone')">
                  <Link class="nav-link" href="/zones" data-key="t-zone" >
                    {{ $t("zone") }}
                  </Link>
                </li>
                <li class="nav-item" v-if="taxiDeliveryEnabled && permissions.includes('view-airport')">
                  <Link class="nav-link" href="/airport" data-key="t-airport" >
                    {{ $t("airport") }}
                  </Link>
                </li>
                <li class="nav-item" v-if="permissions.includes('vehicle-types')">
                  <Link href="/vehicle_type" class="nav-link" data-key="t-type">
                    {{ $t("vehicle_type") }}
                  </Link>
                </li>
                <li class="nav-item" v-if="taxiDeliveryEnabled && permissions.includes('rental-package')">
                  <Link href="/rental-package-types" class="nav-link" data-key="t-rental">
                    {{ $t("rental-package") }}
                  </Link>
                </li>
                <li class="nav-item" v-if="permissions.includes('vehicle-fare')">
                  <Link href="/set-prices" class="nav-link" data-key="t-price" :class="{ 'active': [ '/drivers-levelup','/incentives'].some(path => $page.url.startsWith(path)) }">
                    {{ $t("set-price") }}
                  </Link>
                </li>
                <!-- <li class="nav-item" v-if="permissions.includes('incentives')">
                  <Link href="/incentives" class="nav-link" data-key="t-incentives">
                    {{ $t("incentives") }}
                  </Link>
                </li> -->
                <li class="nav-item" v-if="taxiDeliveryEnabled && permissions.includes('manage-goods-types')">
                  <Link href="/goods-type" class="nav-link" data-key="t-goods-type">
                    {{ $t("goods-type") }}
                  </Link>
                </li>
                <li class="nav-item" v-if="taxiDeliveryEnabled && permissions.includes('app_modules_view')">
                  <Link href="/app_modules" class="nav-link" data-key="t-app_modules">
                    {{ $t("app_modules") }}
                  </Link>
                </li>
              </ul>
            </div>
          </li>
          <li class="nav-item" v-if="taxiDeliveryEnabled && permissions.includes('geo-fencing')">
            <a class="nav-link menu-link" href="#mapview" data-bs-toggle="collapse" role="button"
              aria-expanded="false" aria-controls="mapview">
              <i class="bx bx-map"></i>
              <span data-key="t-geo">{{ $t("geofencing") }}</span>
            </a>
            <div class="menu-dropdown collapse" id="mapview">
              <ul class="nav nav-sm flex-column">
                <li class="nav-item" v-if="permissions.includes('heat-map')">
                  <Link class="nav-link" href="/map/heat_map" data-key="t-heat-map">
                    {{ $t("heat-map") }}
                  </Link>
                </li>
                <li class="nav-item" v-if="permissions.includes('gods-eye')">
                  <Link href="/map/gods_eye" class="nav-link" data-key="t-gods">
                    {{ $t("gods-eye") }}
                  </Link>
                </li>
                <li class="nav-item" v-if="permissions.includes('peak-zone-view')">
                  <Link href="/peak_zone" class="nav-link" data-key="t-peakzone">
                    {{$t("peakzone")}}
                  </Link>
                </li>
              </ul>
            </div>
          </li>
        <li class="nav-item" v-if="taxiDeliveryEnabled && permissions.includes('trip-request-view')">
          <Link href="/rides-request" class="nav-link menu-link" data-key="t-rides-request">
            <i class=" ri-taxi-fill"></i>
            <span data-key="t-trip-requests">{{ $t("trip-requests") }}</span>
          </Link>
        </li>
        <li class="nav-item" v-if="taxiDeliveryEnabled && permissions.includes('manage-delivery-request')">
          <Link href="/delivery-rides-request" class="nav-link menu-link" data-key="t-delivery-rides-request">
            <i class=" bx bx-package"></i>
            <span data-key="t-delivery-requests">{{ $t("delivery-requests") }}</span>
          </Link>
        </li>
          <li class="nav-item" v-if="taxiDeliveryEnabled && permissions.includes('ongoing-request-view')">
            <Link href="/ongoing-rides" class="nav-link menu-link" data-key="t-ongoing-rides">
              <i class=" ri-taxi-fill"></i>
              <span data-key="t-ongoing-requests">{{ $t("ongoing-rides") }}</span>
            </Link>
          </li>
          <li class="nav-item" v-if="taxiDeliveryEnabled && permissions.includes('dispatch-monitor-view')">
            <Link href="/dispatch-monitor" class="nav-link menu-link" data-key="t-dispatch-monitor">
              <i class="ri-radar-line"></i>
              <span data-key="t-dispatch-monitor">{{ $t("dispatch-monitor") }}</span>
            </Link>
          </li>
         
        </div>
          <!--report -->
        <div v-if = "activeMenu === 'Home'"  >
        <li class="menu-title"  v-if="permissions.includes('report-management')">
          <span data-key="t-other">{{ $t("report") }}</span>
        </li>
          <li class="nav-item" v-if="permissions.includes('report-management')">
          <a class="nav-link menu-link" href="#report" data-bs-toggle="collapse" role="button"
            aria-expanded="false" aria-controls="report">
            <i class="ri-file-3-fill"></i>
            <span data-key="t-report"> {{ $t("report") }}</span>
          </a>
          <div class="collapse menu-dropdown" id="report">
            <ul class="nav nav-sm flex-column">
              <li class="nav-item" v-if="permissions.includes('user-report')">
                <Link href="/report/user-report" class="nav-link" data-key="t-user-report">
                  {{ $t("user-report") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('driver-report')">
                <Link href="/report/driver-report" class="nav-link" data-key="t-driver-report">
                  {{ $t("driver-report") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('driver-duty-report')">
                <Link href="/report/driver-duty-report" class="nav-link" data-key="t-driver-duty-report">
                  {{ $t("driver-duty-report") }}
                </Link>
              </li>              
              <li class="nav-item" v-if="permissions.includes('owner-report')">
                <Link href="/report/owner-report" class="nav-link" data-key="t-owner-report">
                  {{ $t("owner-report") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('finance-report')">
                <Link href="/report/finance-report" class="nav-link" data-key="t-finance-report">
                  {{ $t("finance-report") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('fleet-report')">
                <Link href="/report/fleet-report" class="nav-link" data-key="t-fleet-report">
                  {{ $t("fleet_finance_report") }}
                </Link>
              </li>   
               <li class="nav-item" v-if="permissions.includes('franchise-owner-report') && franchise_addons == 1">
                <Link href="/report/franchiseowner-report" class="nav-link" data-key="t-franchiseowner-report">
                  {{ $t("franchiseowner-report") }}
                </Link>
              </li> 
            </ul>
          </div>
        </li>
        </div>
              <!-- Others -->
       <div v-if = "activeMenu === 'Home'"  >
        <li class="menu-title"  v-if="permissions.includes('others')">
          <span data-key="t-other">{{ $t("others") }}</span>
        </li>
        <li class="nav-item"  v-if="permissions.includes('others')">
          <a class="nav-link menu-link" href="#Others" data-bs-toggle="collapse" role="button"
            aria-expanded="false" aria-controls="Others">
            <i class="mdi mdi mdi-dots-horizontal-circle"></i>
            <span data-key="t-dashboards"> {{ $t("others") }}</span>
          </a>
          <div class="collapse menu-dropdown" id="Others">
            <ul class="nav nav-sm flex-column">
              <li class="nav-item" v-if="taxiDeliveryEnabled && permissions.includes('view-sos')">
                <Link href="/sos" class="nav-link" data-key="t-sos">
                  {{ $t("sos") }}
                </Link>
              </li>



              <li class="nav-item" v-if="taxiDeliveryEnabled && permissions.includes('view-cancellation')">
                <Link href="/cancellation" class="nav-link" data-key="t-cancel">
                  {{ $t("cancellation") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('view-faq')">
                <Link href="/faq" class="nav-link" data-key="t-faq">
                  {{ $t("faq") }}
                </Link>
              </li>
                <!-- <li class="nav-item" v-if="permissions.includes('view-mail-template')">
                <Link href="/mail-template" class="nav-link" data-key="t-mail-template">
                  {{ $t("email-template") }}
                </Link>
              </li> -->
            </ul>
          </div>
        </li>
        </div>
        <!-- end Dashboard Menu -->
<!-- users menu -->
      <div  v-if = "activeMenu === 'Users'" class="menu">
        <li class="menu-title">
          <span data-key="t-users"> {{ $t("users") }}</span>
        </li>
        <!-- <li class="nav-item">
            <Link class="nav-link menu-link" href="/user-dashboard">
                <i class=" ri-user-3-line"></i> <span data-key="t-user-dashboard">{{ $t("user-dashboard") }}</span>
            </Link>
        </li> -->
        <li class="nav-item" v-if="permissions.includes('user-management')">
          <a class="nav-link menu-link" href="#customer" data-bs-toggle="collapse" role="button"
            aria-expanded="false" aria-controls="customer" :class="{ 'active': $page.url.startsWith('/user/document') }">
            <i class="ri-team-fill"></i>
            <span data-key="t-customer-management"> {{ $t("customer-management") }}</span>
          </a>
          <div class="collapse menu-dropdown" id="customer">
            <ul class="nav nav-sm flex-column">
              <!-- <li class="nav-item" v-if="permissions.includes('view-users')">
                  <Link class="nav-link" href="/users/user-dashboard" data-key="t-user-dashboard">
                      {{ $t("user-dashboard") }}
                  </Link>
              </li> -->
              <li class="nav-item" v-if="permissions.includes('view-users')">
                <Link href="/users" class="nav-link" data-key="t-user-list" :class="{ 'active': $page.url.startsWith('/user/document') }">
                  {{ $t("user-list") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('manage-user-needed-document') && enable_user_document_upload == 1">
                <Link href="/user-needed-documents" class="nav-link" data-key="t-user-needed-documents">
                  {{ $t("user_needed_documents") }}
                </Link>
              </li> 
              <li class="nav-item" v-if="permissions.includes('view-delete-user')">
                <Link href="/users/deleted-user" class="nav-link" data-key="t-delete-request-users">
                  {{ $t("delete-request-users") }}
                </Link>
              </li>
              
               <li class="nav-item" v-if="permissions.includes('bulk_upload')">
                <Link href="/user-import" class="nav-link menu" data-key="t-roles">
                  {{ $t("user_bulk_upload") }}
                </Link>
              </li>
              
            </ul>
          </div>
        </li>
       <li class="nav-item"  v-if="permissions.includes('wallet-payment')">
          <Link href="/manage-payment" class="nav-link menu-link" data-key="t-rides-request">
            <i class=" ri-wallet-line"></i>
            <span data-key="t-add-wallet-payment">{{ $t("add-wallet-payment") }}</span>
          </Link>
        </li>
        <li class="nav-item" v-if="permissions.includes('drivers-management')">
          <a class="nav-link menu-link" href="#driver" data-bs-toggle="collapse" role="button"
            aria-expanded="false" aria-controls="driver">
            <i class="ri-user-follow-line"></i>
            <span data-key="t-driver-management"> {{ $t("driver-management") }}</span>
          </a>
          <div class="collapse menu-dropdown" id="driver">
            <ul class="nav nav-sm flex-column">
              <li class="nav-item" v-if="permissions.includes('drivers-management')">
                <Link href="/driver-dashboard" class="nav-link" data-key="t-driver-dashboard" :class="{ 'active': $page.url.startsWith('/driver-dashboard') }">
                  {{ $t("driver_dashboard") }}
                </Link>
              </li>
              <!-- <li class="nav-item">
                <Link href="/drivers" class="nav-link" data-key="t-drivers">
                  {{ $t("drivers") }}
                </Link>
              </li> -->
              <li class="nav-item" v-if="permissions.includes('view-approval-pending-drivers')">
                <Link href="/pending-drivers" class="nav-link" data-key="t-pending-drivers" >
                  {{ $t("pending-drivers") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('view-approved-drivers')">
                <Link href="/approved-drivers" class="nav-link" data-key="t-approved-drivers">
                  {{ $t("approved-drivers") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('view-approved-drivers')">
                <Link href="/commission-groups" class="nav-link" data-key="t-commission-groups">
                  {{ $t("commission_groups") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('view-approved-drivers')">
                <Link href="/approved-franchise-driver" class="nav-link" data-key="t-approved-franchise-driver">
                  {{ $t("Approved Franchise Drivers") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('view-approved-drivers')">
                <Link href="/unapproved-franchise-driver" class="nav-link" data-key="t-unapproved-franchise-driver">
                  {{ $t("Unapproved Franchise Drivers") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('view-approved-drivers')">
                <Link href="/franchises-wallet-requests" class="nav-link" data-key="t-franchises-wallet-requests">
                  {{ $t("Franchise Wallet Requests") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('view-approval-pending-drivers')">
                <Link href="/mock-location-detections" class="nav-link" data-key="t-mock-location-detections">
                  {{ $t("Mock Location Detections") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('manage-subscription')">
                <Link href="/subscription" class="nav-link" data-key="t-subscription">
                  {{ $t("subscription") }}
                </Link>
              </li>
              <!-- <li class="nav-item" v-if="permissions.includes('view-drivers-levelup')">
                <Link href="/drivers-levelup" class="nav-link" data-key="t-approved-drivers">
                  {{ $t("drivers-levelup") }}
                </Link>
              </li> -->
              <li class="nav-item" v-if="permissions.includes('driver-rating-list')">
                <Link href="/drivers-rating" class="nav-link" data-key="t-drivers-ratings">
                  {{ $t("drivers-ratings") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('driver-wallet')">
                <BLink class="nav-link " href="#driverwallet" data-bs-toggle="collapse" role="button"
                  aria-expanded="false" aria-controls="driverwallet" data-key="t-driver-wallet">
                  {{ $t("driver-wallet") }}
                </BLink>
                <div class="collapse menu-dropdown" id="driverwallet">
                  <ul class="nav nav-sm flex-column">
                    <li class="nav-item" v-if="permissions.includes('negetive-balance-drivers')">
                      <Link href="/negative-balance-drivers" class="nav-link" data-key="t-negative-balance-drivers"> {{ $t("negative-balance-drivers") }}
                      </Link>
                    </li>
                    <li class="nav-item" v-if="permissions.includes('withdrawal-request-drivers')">
                      <Link href="/withdrawal-request-drivers" class="nav-link" data-key="t-withdrawal-request-drivers"> {{ $t("withdrawal-request-drivers") }}
                      </Link>
                    </li>
                    <li class="nav-item" v-if="permissions.includes('owner-management')">
                      <Link href="/recharge-request-drivers" class="nav-link" data-key="t-recharge-request-drivers">
                        {{ $t("recharge-request-drivers") }}
                      </Link>
                    </li>
                    <li class="nav-item" v-if="permissions.includes('owner-management')">
                      <Link href="/recharge-request-drivers?type=customers" class="nav-link" data-key="t-recharge-request-customers">
                        {{ $t("recharge-request-customers") }}
                      </Link>
                    </li>
                    <li class="nav-item" v-if="permissions.includes('owner-management')">
                      <Link href="/recharge-request-drivers?type=owners" class="nav-link" data-key="t-recharge-request-owners">
                        {{ $t("recharge-request-owners") }}
                      </Link>
                    </li>
                    <li class="nav-item" v-if="permissions.includes('owner-management')">
                      <Link href="/driver-banner-promotion" class="nav-link" data-key="t-driver-banner-promotion">
                        {{ $t("driver-banner-promotion") }}
                      </Link>
                    </li>
                  </ul>
                </div>
              </li>
              <li class="nav-item" v-if="permissions.includes('delete-request-drivers')">
                <Link href="/delete-request-drivers" class="nav-link" data-key="t-delete-request-drivers">
                  {{ $t("delete-request-drivers") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('manage-driver-needed-document')">
                <Link href="/driver-needed-documents" class="nav-link" data-key="t-driver-needed-documents">
                  {{ $t("driver-needed-documents") }}
                </Link>
              </li>
               <li class="nav-item" v-if="permissions.includes('driver_bulk_upload')">
                <Link href="/driver-import" class="nav-link menu" data-key="t-driver-import">
                  {{ $t("driver_bulk_upload") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('manage-driver-bank-info')">
                <Link href="/driver-bank-info" class="nav-link" data-key="t-driver-bank-info">
                  {{ $t("driver-bank-info") }}
                </Link>
              </li>              
            </ul>
          </div>
        </li>
        <li class="nav-item" v-if="permissions.includes('referral-settings-view')">
         <a class="nav-link menu-link" href="#referralMenu" data-bs-toggle="collapse" role="button"
            aria-expanded="false" aria-controls="referralMenu">
            <i class="bx bx-share-alt"></i>
            <span>{{ $t("referral-management") }}</span>
          </a>
          <div class="collapse menu-dropdown" id="referralMenu">
            <ul class="nav nav-sm flex-column">
              <!-- Referral Dashboard -->
              <li class="nav-item" v-if="permissions.includes('referral-dashboard-view')">
                <Link href="/referral-dashboard" class="nav-link">
                  {{ $t("referral-dashboard") }}
                </Link>
              </li>
              <!-- Referral Settings -->
              <li class="nav-item" v-if="permissions.includes('referral-settings-view')">
                <Link href="/referral-settings" class="nav-link">
                  {{ $t("user-referral-settings") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('driver-referral-settings-view')">
                <Link href="/driver-referral-settings" class="nav-link">
                  {{ $t("driver-referral-settings") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('franchiser-referral-settings-view')">
                <Link href="/franchiser-referral-settings" class="nav-link">
                  {{ $t("franchiser-referral-settings") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('franchiser-referral-tracking-view')">
                <Link href="/franchiser-referral-tracking" class="nav-link">
                  {{ $t("franchiser-referral-tracking") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('referral-transaltion-view')">
                <Link href="/referral-translation" class="nav-link">
                  {{ $t("referral-translation") }}
                </Link>
              </li>
            </ul>
          </div>
        </li>
        <div v-if="agent_addons == 1">
          <li class="nav-item" v-if="permissions.includes('agent-management')">
          <a class="nav-link menu-link" href="#agentMenu" data-bs-toggle="collapse" role="button"
              aria-expanded="false" aria-controls="agentMenu">
              <i class="ri-user-settings-line"></i>
              <span>{{ $t("agent_management") }}
                <BBadge variant="primary" class="text-uppercase">{{$t("addon")}}</BBadge>
                <img src="@assets/images/new.gif" alt="Loading..." style="width:50px" />
              </span>
            </a>
            <div class="collapse menu-dropdown" id="agentMenu">
              <ul class="nav nav-sm flex-column">
                <li class="nav-item" v-if="permissions.includes('view-agents')">
                  <Link href="/agents" class="nav-link">
                    {{ $t("agents") }}
                  </Link>
                </li>
                
                <li class="nav-item" v-if="permissions.includes('admin')">
                  <Link href="/withdrawal-request-agents" class="nav-link" data-key="t-withdrawal-request-agents">
                    {{ $t("withdrawal_request_agents") }}
                  </Link>
                </li>
              </ul>
            </div>
          </li> 

        </div> 

        <!-- <li class="nav-item" v-if="permissions.includes('loyalty-rewards')">
          <a class="nav-link menu-link" href="#loyalty" data-bs-toggle="collapse" role="button"
            aria-expanded="false" aria-controls="loyalty">
            <i class="ri-team-fill"></i>
            <span data-key="t-loyalty-management"> {{ $t("loyalty-rewards") }}</span>
          </a>
          <div class="collapse menu-dropdown" id="loyalty">
            <ul class="nav nav-sm flex-column">
              <li class="nav-item" v-if="permissions.includes('incentives')">
                  <Link href="/incentives" class="nav-link" data-key="t-incentives">
                    {{ $t("incentives") }}
                  </Link>
                </li>
              <li class="nav-item" v-if="permissions.includes('referral-settings-view')">
                <Link href="/referral-settings" class="nav-link" data-key="t-referral-settings">
                  {{ $t("referral-settings") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('view-drivers-levelup')">
                <Link href="/drivers-levelup" class="nav-link" data-key="t-approved-drivers">
                  {{ $t("drivers-levelup") }}
                </Link>
              </li>
              
            </ul>
          </div>
        </li> -->
        <li class="nav-item" v-if="permissions.includes('admin')">
          <a class="nav-link menu-link" href="#admin" data-bs-toggle="collapse" role="button"
            aria-expanded="false" aria-controls="admin">
            <i class=" ri-group-line"></i>
            <span data-key="t-admin-management"> {{ $t("admin-management") }}</span>
          </a>
          <div class="collapse menu-dropdown" id="admin">
            <ul class="nav nav-sm flex-column">
              <li class="nav-item" v-if="permissions.includes('admin')">
                <Link href="/admins" class="nav-link" data-key="t-admins">
                  {{ $t("admins") }}
                </Link>
              </li>
            </ul>
          </div>
        </li>
        <!-- franchise -->
        <li class="nav-item" v-if="permissions.includes('franchise-owner-management') && franchise_addons == 1">
          <a class="nav-link menu-link" href="#franchise" data-bs-toggle="collapse" role="button"
            aria-expanded="false" aria-controls="franchise">
            <i class=" ri-group-line"></i>
            <span data-key="t-franchise-management"> {{ $t("franchise-management") }}
              
                <BBadge variant="primary" class="text-uppercase">{{$t("addon")}}</BBadge>
                <img src="@assets/images/new.gif" alt="Loading..." style="width:50px" />
            </span>
          </a>
          <div class="collapse menu-dropdown" id="franchise">
            <ul class="nav nav-sm flex-column">
              <li class="nav-item" v-if="permissions.includes('access-franchise-owner-dashboard')">
                <Link href="/franchiseowner-dashboard" class="nav-link" data-key="t-franchise-dashboard">
                  {{ $t("franchise-dashboard") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('manage-franchise-detail')">
                <Link href="/employee-franchise" class="nav-link" data-key="t-franchise-details">
                  {{ $t("franchise-details") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('manage-franchise-owner')">
                <Link href="/manage-franchise-owner" class="nav-link" data-key="t-manage-franchise-owners">
                  {{ $t("manage-franchise-owners") }}
                </Link>
              </li>
               <li class="nav-item" v-if="permissions.includes('manage-franchise-drivers')">
                <BLink class="nav-link" href="#franchise-driver" data-bs-toggle="collapse" role="button"
                  aria-expanded="false" aria-controls="franchise" data-key="t-franchise-management">
                  {{ $t("franchise-driver-management") }}
                </BLink>
                <div class="collapse menu-dropdown" id="franchise-driver">
                  <ul class="nav nav-sm flex-column">
                    <li class="nav-item" v-if="permissions.includes('view-franchise-approved-drivers')">
                      <Link href="/approved-franchise-drivers" class="nav-link" data-key="t-franchise-approved-drivers">
                        {{ $t("franchise-approved-drivers") }}
                      </Link>
                    </li>
                    <li class="nav-item" v-if="permissions.includes('view-franchise-pending-drivers')">
                      <Link href="/pending-franchise-drivers" class="nav-link" data-key="t-pending-franchise-drivers">
                        {{ $t("franchise-pending-drivers") }}
                      </Link>
                    </li>
                  </ul>
                </div>
              </li>
              <li class="nav-item" v-if="permissions.includes('manage-franchise-owner-needed-document')"> 
                <Link href="/franchise-owner-needed-documents" class="nav-link" data-key="t-franchise-owner-needed-document">
                  {{ $t("franchise-owner-needed-document") }}
                </Link>
              </li>
              
              <li class="nav-item mt-4"  v-if="permissions.includes('withdrawal-franchise')">
                <Link class="nav-link" href="/franchise/withdrawal-request" data-key="t-withdrawal-franchise">
                  {{ $t("withdrawal") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('franchise-withdrawal-request')"> 
                <Link href="/withdrawal-request-franchise" class="nav-link" data-key="t-withdrawal-request-franchise">
                  {{ $t("withdrawal_request_franchise") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('manage-franchise-promo')"> 
                <Link href="/franchise/promo-code" class="nav-link" data-key="t-franchise-promo-code">
                  {{ $t("franchise_promo_code") }}
                </Link>
              </li>
            </ul>
          </div>
        </li>
        
        <li class="nav-item" v-if="taxiDeliveryEnabled && permissions.includes('owner-management')">
          <a class="nav-link menu-link" href="#owner" data-bs-toggle="collapse" role="button"
            aria-expanded="false" aria-controls="admin">
            <i class="ri-dashboard-2-line"></i>
            <span data-key="t-owner-management">{{ $t("owner-management") }}</span>
          </a>
          <div class="collapse menu-dropdown" id="owner">
            <ul class="nav nav-sm flex-column">              
            <li class="nav-item" v-if="permissions.includes('access-owner-dashboard')">
                <Link class="nav-link" href="/owner-dashboard"><span data-key="t-owner-dashboard">{{ $t("owner-dashboard") }}</span>
                </Link>
            </li>
              <li class="nav-item" v-if="permissions.includes('manage-owner')">

                <Link href="/manage-owners" class="nav-link" data-key="t-manage-owners">
                  {{ $t("manage-owners") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('manage-owner')">
                <Link href="/manage-franchiser" class="nav-link" data-key="t-manage-franchiser">
                  {{ $t("manage-franchiser") || "Manage Franchiser" }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('owner-management')">
                <Link href="/recharge-request-drivers" class="nav-link" data-key="t-recharge-request-drivers">
                  {{ $t("recharge-request-drivers") || "Recharge Requests (Drivers)" }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('owner-management')">
                <Link href="/recharge-request-drivers?type=customers" class="nav-link" data-key="t-recharge-request-customers">
                  {{ $t("recharge-request-customers") || "Recharge Requests (Customers)" }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('owner-management')">
                <Link href="/recharge-request-drivers?type=owners" class="nav-link" data-key="t-recharge-request-owners">
                  {{ $t("recharge-request-owners") || "Recharge Requests (Owners)" }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('owner-management')">
                <Link href="/driver-banner-promotion" class="nav-link" data-key="t-driver-banner-promotion">
                  {{ $t("driver-banner-promotion") || "Driver Banner Promotion" }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('view-approval-pending-drivers')">
                <Link href="/mock-location-detections" class="nav-link" data-key="t-mock-location-detections">
                  {{ $t("mock-location-detections") || "Mock Location Detections" }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('view-approved-drivers')">
                <Link href="/franchises-wallet-requests" class="nav-link" data-key="t-franchises-wallet-requests">
                  {{ $t("franchises-wallet-requests") || "Franchise Wallet Requests" }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('owner-management')">
                <Link href="/my-franchiser-referrals" class="nav-link" data-key="my-franchiser-referrals">
                  {{ $t("my-franchiser-referrals") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('owner-management')">
                <Link href="/franchise-wallet-requests" class="nav-link" data-key="franchise-wallet-requests">
                  {{ $t("Wallet Requests") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('manage-owner')">

                <Link href="/withdrawal-request-owners" class="nav-link" data-key="t-owner-wallet">
                  {{ $t("owner-wallet") }}
                </Link>
              </li>              
              <li class="nav-item" v-if="permissions.includes('manage-fleet')">
                <BLink class="nav-link" href="#fleet" data-bs-toggle="collapse" role="button"
                  aria-expanded="false" aria-controls="fleet" data-key="t-fleet-management">
                  {{ $t("fleet-management") }}
                </BLink>
                <div class="collapse menu-dropdown" id="fleet">
                  <ul class="nav nav-sm flex-column">
                    <li class="nav-item" v-if="permissions.includes('view-approved-fleet-drivers')">
                      <Link href="/fleet-drivers" class="nav-link" data-key="t-drivers"> {{ $t("fleet-drivers") }}
                      </Link>
                    </li>
                    <li class="nav-item" v-if="permissions.includes('view-pending-fleet-drivers')">
                      <Link href="/fleet-drivers/pending" class="nav-link" data-key="t-drivers"> {{ $t("fleet-pending-drivers") }}
                      </Link>
                    </li>
                    <li class="nav-item" v-if="permissions.includes('fleet-driver-document-view')">
                      <Link href="/fleet-needed-documents" class="nav-link" data-key="t-fleet-needed-document">  {{ $t("fleet-needed-document") }}
                      </Link>
                    </li>
                    <li class="nav-item" v-if="permissions.includes('view-fleet')">
                      <Link href="/manage-fleet" class="nav-link" data-key="t-manage-fleet"> {{ $t("manage-fleet") }}
                      </Link>
                    </li>
                  </ul>
                </div>
              </li>
              <li class="nav-item" v-if="permissions.includes('manage-owner-needed-document')"> 
                <Link href="/owner-needed-documents" class="nav-link" data-key="t-owner-needed-document">
                  {{ $t("owner-needed-document") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('view-delete-owner')">
                <Link href="/manage-owners/deleted-owner" class="nav-link" data-key="t-delete-request-owners">
                  {{ $t("delete-request-owners") }}
                </Link>
              </li>
                <li class="nav-item" v-if="permissions.includes('owner-booking')">
                <Link class="nav-link" href="/owner/bookride"><span data-key="t-owner-booking">{{ $t("bookings") }}</span>
                </Link>
            </li>
            </ul>
          </div>
        </li>
        
        <div v-if="supportTicket == 1">
          <li class="nav-item" v-if="permissions.includes('view-support-management')">
          <a class="nav-link menu-link" href="#support" data-bs-toggle="collapse" role="button"
            aria-expanded="false" aria-controls="report">
            <i class="bx bx-support"></i>
            <span data-key="t-report"> {{ $t("support_management") }}</span>
          </a>
          <div class="collapse menu-dropdown" id="support">
            <ul class="nav nav-sm flex-column">
               <!-- <li class="nav-item" v-if="permissions.includes('view-category')">
                <Link href="/category" class="nav-link" data-key="t-category">
                  {{ $t("category") }}
                </Link>
              </li>    -->
              <li class="nav-item" v-if="permissions.includes('view-ticket-title')">
                <Link href="/title" class="nav-link" data-key="t-ticket_title">
                  {{ $t("ticket_title") }}
                </Link>
              </li>    
              <li class="nav-item" v-if="permissions.includes('view-support-ticket')">
                <Link href="/support-tickets" class="nav-link" data-key="t-ticket_title">
                  {{ $t("support_tickets") }}
                </Link>
              </li>        
            </ul>
          </div>
        </li>
        </div>        
      </div>
        
<!-- user management end -->
 <!-- configuration management -->
      <div  v-if = "activeMenu === 'Settings'" class="menu">
        <li class="menu-title">
          <span data-key="t-configuration"> {{ $t("configuration") }}</span>
        </li>
        <li class="nav-item" v-if="permissions.includes('manage-business-settings')">
          <a class="nav-link menu-link" href="#businesssetting" data-bs-toggle="collapse" role="button"
            aria-expanded="false" aria-controls="businesssetting">
            <i class="ri-settings-5-fill"></i>
            <span data-key="t-business-settings">{{ $t("business-settings") }}</span>
          </a>
          <div class="collapse menu-dropdown" id="businesssetting">
            <ul class="nav nav-sm flex-column">
              <li class="nav-item" v-if="permissions.includes('general-settings-view')">
                <Link href="/general-settings" class="nav-link" data-key="t-general-settings">
                  {{ $t("general-settings") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('general-settings-view')">
                <Link href="/module-settings" class="nav-link" data-key="t-module-settings">
                  {{ $t("module-settings") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('customization-settings-view')">
                <Link href="/customization-settings" class="nav-link" data-key="t-customization-settings">
                  {{$t("customization-settings")}}
                </Link>
              </li>
              <!-- <li class="nav-item" v-if="permissions.includes('peak-zone-settings-view')">
                <Link href="/peakzone-setting" class="nav-link" data-key="t-peakzone-setting">
                  {{$t("peakzone-setting")}}
                </Link>
              </li> -->
              <li class="nav-item" v-if="permissions.includes('transport-ride-settings-view')">
                <Link href="/transport-ride-settings" class="nav-link" data-key="t-transport-ride-settings">
                  {{ $t("transport-ride-settings") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('bid-ride-settings-view')">
                <Link href="/bid-ride-settings" class="nav-link" data-key="t-bid-ride-settings">
                  {{ $t("bid-ride-settings") }}
                </Link>
              </li>
            </ul>
          </div>
        </li>
        <li class="nav-item" v-if="permissions.includes('manage-app-settings')">
          <a class="nav-link menu-link" href="#appsetting" data-bs-toggle="collapse" role="button"
            aria-expanded="false" aria-controls="appsetting">
            <i class="mdi mdi mdi-cellphone-cog"></i>
            <span data-key="t-app-settings">{{ $t("app-settings") }}</span>
          </a>
          <div class="collapse menu-dropdown" id="appsetting">
            <ul class="nav nav-sm flex-column">
              <li class="nav-item" v-if="permissions.includes('wallet-settings-view')">
                <Link href="/wallet-settings" class="nav-link" data-key="t-wallet-settings">
                  {{ $t("wallet-settings") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('tip-settings-view')">
                <Link href="/tip-settings" class="nav-link" data-key="t-tip-settings">
                  {{ $t("tip-settings") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('manage-country')">
                <Link href="/country" class="nav-link" data-key="t-country">
                  {{ $t("country") }}
                </Link>
              </li>
             
              <li class="nav-item" v-if="permissions.includes('onboarding-screen-settings-view')">
                <Link href="/onboarding-screen" class="nav-link" data-key="t-onboard-screens">
                  {{ $t("onboard-screens") }}
                </Link>
              </li>
            </ul>
          </div>
        </li>
        <li class="nav-item" v-if="permissions.includes('manage-third-party-settings')">
          <a class="nav-link menu-link" href="#thirdpartysetting" data-bs-toggle="collapse" role="button"
            aria-expanded="false" aria-controls="thirdpartysetting">
            <i class="mdi mdi mdi-cogs"></i>
            <span data-key="t-third-party-settings">{{ $t("third-party-settings") }}</span>
          </a>
          <div class="collapse menu-dropdown" id="thirdpartysetting">
            <ul class="nav nav-sm flex-column">
              <li class="nav-item" v-if="permissions.includes('payment-gateway-settings-view')">
                <Link href="/payment-gateway" class="nav-link" data-key="t-payment-gateway">
                  {{ $t("payment-gateway-settings") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('sms-gateway-settings-view')">
                <Link href="/sms-gateway" class="nav-link" data-key="t-sms-gateway">
                  {{ $t("sms-gateway-settings") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('firebase-settings-view')">
                <Link href="/firebase" class="nav-link" data-key="t-firebase">
                  {{ $t("firebase-settings") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('map-settings-view')">
                <Link href="/map-setting" class="nav-link" data-key="t-map-settings">
                  {{ $t("map-settings") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('osm-map-setting')">
                <Link href="/osm-map-setting" class="nav-link" data-key="t-osm-map-settings">
                  {{ $t("osm-map-settings") || 'OSM Map Settings' }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('map-show-setting')">
                <Link href="/map-show" class="nav-link" data-key="t-map-show">
                  {{ $t("map_show") }}
                </Link>
              </li>
              <!-- <li class="nav-item">
                <Link href="" class="nav-link" data-key="t-translation">
                  {{ $t("translation") }}
                </Link>
              </li> -->
              <li class="nav-item" v-if="permissions.includes('mail-configuration-view')">
                <Link href="/mail-configuration" class="nav-link" data-key="t-mail-configuration">
                  {{ $t("mail-configuration") }}
                </Link>
              </li>
              <!-- <li class="nav-item" v-if="permissions.includes('map-apis-view')">
                <Link href="/map-apis" class="nav-link" data-key="t-map-apis">
                  {{ $t("map-apis") }}
                </Link>
              </li> -->
              <li class="nav-item" v-if="permissions.includes('recaptcha-view')">
                <Link href="/recaptcha" class="nav-link" data-key="t-recaptcha">
                  {{ $t("recaptcha") }}
                </Link>
              </li>
              <!-- <li class="nav-item" v-if="permissions.includes('invoice-configuration-view')">
                <Link href="/invoice-configuration" class="nav-link" data-key="t-invoice-configuration">
                  {{ $t("invoice-configuration") }}
                </Link>
              </li> -->
              <li class="nav-item" v-if="permissions.includes('notification-channel-view')">
                <Link href="/notification-channel" class="nav-link" data-key="t-notification-channel">
                  {{ $t("notification-channel") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('notification-channel-view')">
                <Link href="/ai-setup" class="nav-link" data-key="t-notification-channel">
                  {{ $t("ai-setup") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('social-auth-settings')">
                <Link href="/social-auth-settings" class="nav-link" data-key="t-social-auth-settings">
                  {{ $t("social-auth-settings") || "Social Auth Settings" }}
                </Link>
              </li>
            </ul>
          </div>
        </li>
        <li class="nav-item" v-if="permissions.includes('addons')">
          <a class="nav-link menu-link" href="#addons" data-bs-toggle="collapse" role="button"
            aria-expanded="false" aria-controls="cms">
            <i class="ri-add-circle-line"></i>
            <span data-key="t-addons">{{ $t("addons") }}</span>
          </a>
          <div class="collapse menu-dropdown" id="addons">
            <ul class="nav nav-sm flex-column">
              <li class="nav-item" v-if="permissions.includes('dispathcer_addons')">
                <Link href="/dispatcher-addons" class="nav-link" data-key="t-dispathcer_addons">
                  {{ $t("dispatcher-addons") }}
                </Link>
              </li>
              
              <li class="nav-item" v-if="permissions.includes('franchise_addons')">
                <Link href="/franchise-addons" class="nav-link" data-key="t-franchise_addons">
                <span> {{ $t("franchise_addons") }}
                  <BBadge variant="primary" class="text-uppercase">{{$t("new")}}</BBadge>
                </span>
                </Link>
              </li> 
               <!-- <li class="nav-item" v-if="permissions.includes('agent_addons')">
                <Link href="/agent-addons" class="nav-link" data-key="t-agent_addons">
                <span> {{ $t("agent_addons") }}
                  <BBadge variant="primary" class="text-uppercase">{{$t("new")}}</BBadge>
                </span>
                </Link>
              </li>  -->
            </ul>
          </div>
        </li>
        <li class="nav-item" v-if="showWhatsAppMenu">
          <a class="nav-link menu-link" href="#whatsapp" data-bs-toggle="collapse" role="button"
            aria-expanded="false" aria-controls="whatsapp">
            <i class="ri-whatsapp-line"></i>
            <span data-key="t-whatsapp">{{ $t("whatsapp") || "WhatsApp" }}</span>
          </a>
          <div class="collapse menu-dropdown" id="whatsapp">
            <ul class="nav nav-sm flex-column">
              <li class="nav-item" v-if="permissions.includes('whatsapp_configuration')">
                <Link href="/whatsapp/admin/configuration" class="nav-link">
                  {{ $t("whatsapp_configuration") || "Configuration" }}
                </Link>
              </li>
              <li class="nav-item" v-if="whatsappAddonEnabled && permissions.includes('whatsapp_sessions')">
                <Link href="/whatsapp/admin/sessions" class="nav-link">
                  {{ $t("whatsapp_sessions") || "Sessions" }}
                </Link>
              </li>
              <li class="nav-item" v-if="whatsappAddonEnabled && permissions.includes('whatsapp_conversations')">
                <Link href="/whatsapp/admin/conversations" class="nav-link">
                  {{ $t("whatsapp_conversations") || "Conversations" }}
                </Link>
              </li>
              <li class="nav-item" v-if="whatsappAddonEnabled && permissions.includes('whatsapp_message_logs')">
                <Link href="/whatsapp/admin/message-logs" class="nav-link">
                  {{ $t("whatsapp_message_logs") || "Message Logs" }}
                </Link>
              </li>
              <li class="nav-item" v-if="whatsappAddonEnabled && permissions.includes('whatsapp_templates')">
                <Link href="/whatsapp/admin/templates" class="nav-link">
                  {{ $t("whatsapp_templates") || "Templates" }}
                </Link>
              </li>
              <li class="nav-item" v-if="whatsappAddonEnabled && permissions.includes('whatsapp_flow_editor')">
                <Link href="/whatsapp/admin/flows" class="nav-link">
                  {{ $t("whatsapp_flow_editor") || "Flow Editor" }}
                </Link>
              </li>
              <li class="nav-item" v-if="whatsappAddonEnabled && permissions.includes('whatsapp_reports')">
                <Link href="/whatsapp/admin/reports" class="nav-link">
                  {{ $t("whatsapp_reports") || "Reports" }}
                </Link>
              </li>
            </ul>
          </div>
        </li>
        <li class="nav-item" v-if="permissions.includes('single_landing_page')">
          <a class="nav-link menu-link" href="#single-landing-page" data-bs-toggle="collapse" role="button"
            aria-expanded="false" aria-controls="single-landing-page">
            <i class="ri-macbook-line"></i>
            <span data-key="t-single-landing-page">{{ $t("cms-single-landing-page") }}</span>
          </a>
          <div class="collapse menu-dropdown" id="single-landing-page">
            <ul class="nav nav-sm flex-column">
             <li class="nav-item" v-if="permissions.includes('single_landing_page')">
                <Link href="/single-landing-page" class="nav-link" data-key="t-single-landing-page">
                  {{ $t("landing_page") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('single_header_footer')">
                <Link href="/single-landing-header-footer" class="nav-link" data-key="t-single-landing-header-footer">
                  {{ $t("landing_header_footer") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('single_landing_page')">
                <Link href="/landing-sections" class="nav-link" data-key="t-landing-sections">
                  {{ $t("lcms_landing_sections") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('single_landing_page')">
                <Link href="/landing-modules" class="nav-link" data-key="t-landing-modules">
                  {{ $t("lcms_landing_modules") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('single_landing_page')">
                <Link href="/landing-legal-pages" class="nav-link" data-key="t-landing-legal-pages">
                  {{ $t("lcms_legal_pages") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('single_landing_page')">
                <Link href="/landing-applications" class="nav-link" data-key="t-landing-applications">
                  {{ $t("lcms_applications") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('single_landing_page')">
                <Link href="/landing-newsletter" class="nav-link" data-key="t-landing-newsletter">
                  {{ $t("lcms_newsletter") }}
                </Link>
              </li>
            </ul>
          </div>
        </li>
      </div>
      
        
 <!-- Masters management -->
      <div   v-if ="activeMenu === 'Masters'" class="menu">
        <li class="menu-title">
          <span data-key="t-masters"> {{ $t("masters") }}</span>
        </li>
        <li class="nav-item" v-if="permissions.includes('masters')">
          <a class="nav-link menu-link" href="#Masters" data-bs-toggle="collapse" role="button"
            aria-expanded="false" aria-controls="Masters">
            <i class=" bx bx-file"></i>
            <span data-key="t-masters"> {{ $t("masters") }}</span>
          </a>
          <div class="collapse menu-dropdown" id="Masters">
            <ul class="nav nav-sm flex-column">
              <li class="nav-item" v-if="permissions.includes('languages')">
                <Link href="/languages" class="nav-link menu" data-key="t-language">
                  {{ $t("language") }}
                </Link>
              </li>
              <li class="nav-item" v-if="taxiDeliveryEnabled && permissions.includes('preference_view')">
                <Link href="/preferences" class="nav-link" data-key="t-preferences">
                  {{ $t("preferences") }}
                </Link>
              </li>
              <li class="nav-item" v-if="permissions.includes('roles')">
                <Link href="/roles" class="nav-link menu" data-key="t-roles">
                  {{ $t("roles") }}
                </Link>
              </li>
              <!-- <li class="nav-item" v-if="permissions.includes('banner_image')">
                <Link href="/banner-image" class="nav-link" data-key="t-banner-image">
                  {{ $t("banner-image") }}
                </Link>
              </li> -->

            </ul>
          </div>
        </li>
      </div>
      

        
    </ul>
  </template>
</BContainer></template>
  <style>
.ltr .navbar-menu .navbar-nav .nav-sm .nav-link:before {
    content: "";
    width: 8px;
    height: 8px;
    border-radius: 50%;
    position: absolute;
    left: 2px;
    top: 14.5px;
    opacity: 0.8;
}
</style>

<?php

namespace App\Base\Constants\Auth;

class Permission
{
//nav lis
    const ACCESS_HOME = 'access-home';
    const ACCESS_USER_NAV_LIST = 'access-user-nav-list';
    const ACCESS_SETTINGS_NAV_LIST = 'access-settings-nav-list';
    const ACCESS_MASTER_NAV_LIST = 'access-master-nav-list';



/* Dashboard and dispatcher*/
    const ACCESS_DASHBOARD = 'access-dashboard';
    const ACCESS_OWNER_DASHBOARD = 'access-owner-dashboard';
    const DISPATCHER = 'dispatcher';
    const CHAT = 'chat';
    const OTHERS = 'others';
    const ACCESS_NOTIFICATIONS = 'access-notifications';
    const ACCESS_FRANCHISE_OWNER_DASHBOARD = 'access-franchise-owner-dashboard';


    const PROMOTIONS_MANAGEMENT = 'promotion-management';
//* Promo code */
    const MANAGE_PROMO = 'manage-promo';
    const ADD_PROMO = 'add-promo';
    const EDIT_PROMO = 'edit-promo';
    const TOGGLE_PROMO = 'toggle-promo';
    const DELETE_PROMO = 'delete-promo';

//* Subscription */
    const MANAGE_SUBSCRIPTION = 'manage-subscription';
    const ADD_SUBSCRIPTION = 'add-subscription';
    const EDIT_SUBSCRIPTION = 'edit-subscription';
    const TOGGLE_SUBSCRIPTION = 'toggle-subscription';
    const DELETE_SUBSCRIPTION = 'delete-subscription';

// price management
    const PRICE_MANAGEMENT = 'price-management';
/* Service-Location */
    const SERVICE_LOCATION = 'service-location';
    const ADD_SERVICE_LOCATION = 'add_service_Location';
    const EDIT_SERVICE_LOCATION = 'edit_service_Location';
    const DELETE_SERVICE_LOCATION = 'delete_service_Location';
    const TOGGLE_SERVICE_LOCATION = 'toggle_service_Location'; 
/* Zone */
    const VIEW_ZONE = 'view-zone';
    const VIEW_ZONE_MAP = 'view-zone-map';
    const ADD_ZONE = 'add-zone';
    const EDIT_ZONE = 'edit-zone';
    const DELETE_ZONE = 'delete-zone';
    const TOGGLE_ZONE = 'toggle-zone';
    const ZONE_SURGE = 'zone-surge';
    const UPDATE_ZONE_SURGE = 'update-zone-surge';

//Vehicle Types 
    const VEHICLE_TYPES = 'vehicle-types';
    const ADD_TYPES = 'add-vehicle-types';
    const EDIT_TYPES = 'edit-vehicle-types';
    const DELETE_TYPES = 'delete-vehicle-types';
    const TOGGLE_TYPES = 'toggle-vehicle-types';
// rental package
    const RENTAL_PACKAGE = 'rental-package';
    const ADD_RENTAL_PACKAGE = 'add-rental-package';
    const EDIT_RENTAL_PACKAGE = 'edit-rental-package';
    const DELETE_RENTAL_PACKAGE = 'delete-rental-package';
    const TOGGLE_RENTAL_PACKAGE = 'toggle-rental-package';
/* Vehicle Fare */
    const SET_PRICE = 'vehicle-fare';
    const ADD_PRICE = 'add-price';
    const EDIT_PRICE= 'edit-price';
    const DELETE_PRICE = 'delete-price';
    const TOGGLE_PRICE = 'toggle-price';
    const ADD_PACKAGE_PRICE = 'add-package-price';
/* incentives */
    const INCENTIVE = 'incentives';
    const UPDATE_INCENTIVE = 'update-incentives';
// Manage Goods Type
    const GOODS_TYPES = 'manage-goods-types';
    const ADD_GOODS_TYPES = 'add-goods-types';
    const EDIT_GOODS_TYPES = 'edit-goods-types';
    const DELETE_GOODS_TYPES = 'delete-goods-types';
    const TOGGLE_GOODS_TYPES = 'toggle-goods-types'; 

/*geo-fencing*/
    const GEO_FENCING = 'geo-fencing';
    const HEAT_MAP = 'heat-map';
    const GODS_EYE = 'gods-eye';

/* SOS */
    const VIEW_SOS = 'view-sos';
    const DELETE_SOS = 'delete-sos';
    const EDIT_SOS = 'edit-sos';
    const ADD_SOS = 'add-sos';
    const TOGGLE_SOS = 'toggle-sos';

//Notifications
    const VIEW_NOTIFICATIONS = 'view-notifications';
    const ADD_NOTIFICATIONS = 'add-notifications';
    const EDIT_NOTIFICATIONS ='edit-notifications';
    const DELETE_NOTIFICATIONS = 'delete-notifications';

//cancelation
    const VIEW_CANCELLATION_REASON = 'view-cancellation';
    const ADD_CANCELLATION = 'add-cancellation';
    const EDIT_CANCELLATION = 'edit-cancellation';
    const DELETE_CANCELLATION = 'delete-cancellation';
    const TOGGLE_CANCELLATION = 'toggle-cancellation';

//FAQ
     const VIEW_FAQ = 'view-faq';
     const DELETE_FAQ = 'delete-faq';
     const EDIT_FAQ = 'edit-faq';
     const ADD_FAQ = 'add-faq';
     const TOGGLE_FAQ = 'toggle-faq';


//mail template
const VIEW_MAIL_TEMPLATE = 'view-mail-template';
const DELETE_MAIL_TEMPLATE = 'delete-mail-template';
const EDIT_MAIL_TEMPLATE = 'edit-mail-template';
const ADD_MAIL_TEMPLATE = 'add-mail-template';
const TOGGLE_MAIL_TEMPLATE = 'toggle-mail-template';
// users menu 
/* Users */
    const USER_MANAGEMENT = 'user-management';
    const VIEW_USERS = 'view-users';
    const DELETE_USER = 'delete-user';
    const EDIT_USER = 'edit-user';
    const ADD_USER = 'add-user';
    const TOGGLE_USER = 'toggle-user';
    const VIEW_USER_PROFILE = 'view-user-profile';
    const VIEW_DELETE_USER = 'view-delete-user';

/* Drivers management*/
    const DRIVERS_MANAGEMENT = 'drivers-management';
    const VIEW_APPROVAL_PENDING_DRIVERS = 'view-approval-pending-drivers';
    const VIEW_APPROVED_DRIVERS = 'view-approved-drivers';
    const ADD_DRIVER = 'add-driver';
    const EDIT_DRIVER ='edit-driver';
    const DELETE_DRIVER = 'delete-driver';
    const VIEW_DRIVER_PROFILE = 'view-driver-profile';
    const DRIVER_APPROVAL = 'driver-approval';
    CONST DRIVER_DISAPPROVAL = 'driver-disapproval';
    const DRIVER_UPLOAD_DOCUMENTS = 'driver-upload-documents';
    const VIEW_DRIVERS_LEVELUP = 'view-drivers-levelup';
    const CHANGE_REWARD_VALUE = 'change-reward-value';
    const ADD_DRIVER_LEVELUP = 'add-drivers-levelup';
    const EDIT_DRIVER_LEVELUP = 'edit-drivers-levelup';
    const DELETE_DRIVER_LEVELUP = 'delete-drivers-levelup';
    const DRIVER_RATING_LIST = 'driver-rating-list';
    const DRIVER_RATING_VIEW = 'driver-rating-view';
    const DRIVER_WALLET = 'driver-wallet';
    const NEGETIVE_BALANCE_DRIVERS = 'negetive-balance-drivers';
    const WITHDRAWAL_REQUEST_DRIVERS = 'withdrawal-request-drivers';
    const DELETE_REQ_DRIVERS = 'delete-request-drivers';
// Manage Driver Needed Doc
    const MANAGE_DRIVER_NEEDED_DOC = 'manage-driver-needed-document';
    const ADD_DRIVER_NEEEDED_DOC = 'add-driver-needed-document';
    const EDIT_DRIVER_NEEEDED_DOC = 'edit-driver-needed-document';
    const DELETE_DRIVER_NEEEDED_DOC = 'delete-driver-needed-document';
    const TOGGLE_DRIVER_NEEEDED_DOC = 'toggle-driver-needed-document';   

//mange drivers bank info
    const MANAGE_DRIVER_BANK_INFO = 'manage-driver-bank-info';
    const TOGGLE_BANK_INFO = 'toggle-bank-info';

//loyalty-rewards
    const LOYALTY_REWARDS = 'loyalty-rewards';

/* Referral Management */
    
    const REFERRAL_DASHBOARD_VIEW = 'referral-dashboard-view';  
    const DRIVER_REFERRAL_SETTINGS_VIEW = 'driver-referral-settings-view';
    const REFERRAL_TRANSLATION_VIEW = 'referral-transaltion-view';
/* Agent Management */
   const AGENT_MANAGEMENT = 'agent-management';
   const VIEW_AGENTS = 'view-agents';
   const CREATE_AGENTS = 'create-agents';
   const EDIT_AGENTS = 'edit-agent';
   const DELETE_AGENTS = 'delete-agent';
   const TOGGLE_AGENTS = 'toggle-agent';
   const AGENT_VIEW_PROFILE = 'agent-view-profile';
   const VIEW_AGENT_COMMISSION = 'agent-commission-view';
   const ADD_AGENT_COMMISSION = 'add-agent-commission';
   const EDIT_AGENT_COMMISSION = 'edit-agent-commission';
   const DELETE_AGENT_COMMISSION = 'delete-agent-commission';

/* Admin  */
    const ADMIN_MANAGEMENT = 'admin-management';
    const ADMIN = 'admin';
    const CREATE_ADMIN = 'add-admin';
    const EDIT_ADMIN = 'edit-admin';
    const DELETE_ADMIN = 'delete-admin';
    const TOGGLE_ADMIN = 'toggle-admin';   
    
/*Reports*/
    const REPORT_MANAGEMENT = 'report-management';
    const USER_REPORT = 'user-report';
    const DRIVER_REPORT = 'driver-report';
    const DRIVER_DUTY_REPORT = 'driver-duty-report';
    const FINANCE_REPORT = 'finance-report';
    const OWNER_REPORT ='owner-report';
    const FLEET_REPORT = 'fleet-report';

/* SUPPORT-Tickets-Management */
    const VIEW_SUPPORT_MANAGEMENT = 'view-support-management';


    /* SUPPORT-TICKET TITLE */
    const VIEW_TICKET_TITLE = 'view-ticket-title';
    const ADD_TICKET_TITLE = 'add-ticket-title';
    const EDIT_TICKET_TITLE = 'edit-ticket-title';
    const DELETE_TICKET_TITLE = 'delete-ticket-title';
    const TOGGLE_TICKET_TITLE = 'toggle-ticket-title';

      /* SUPPORT-TICKET  */
      const VIEW_SUPPORT_TICKET = 'view-support-ticket';

/* Manage Owner */ 
    const OWNER_MANAGEMENT = 'owner-management';
    const MANAGE_OWNER = 'manage-owner';
    const ADD_OWNER = 'add-owner';
    const EDIT_OWNER = 'edit-owner';
    const DELETE_OWNER = 'delete-owner';
    const TOGGLE_OWNER_STATUS = 'toggle-owner';
    const VIEW_OWNER_DOCUMENT = 'view-owner-document';
    const VIEW_DELETE_OWNER = 'view-delete-owner';
    const VIEW_OWNER_PROFILE = 'view-owner-profile';

// Manage Owner Needed Doc
    const MANAGE_OWNER_NEEDED_DOC = 'manage-owner-needed-document';
    const ADD_OWNER_NEEEDED_DOC = 'add-owner-needed-document';
    const EDIT_OWNER_NEEEDED_DOC = 'edit-owner-needed-document';
    const DELETE_OWNER_NEEEDED_DOC = 'delete-owner-needed-document';
    const TOGGLE_OWNER_NEEEDED_DOC = 'toggle-owner-needed-document';

/* Manage Fleets */ 
    const MANAGE_FLEET = 'manage-fleet';
    const VIEW_FLEET = 'view-fleet';
    const CREATE_FLEET = 'add-fleet';
    const EDIT_FLEET = 'edit-fleet';
    const DELETE_FLEET = 'delete-fleet';
    const TOGGLE_FLEET = 'toggle-fleet';
    const FLEET_APPROVE = 'fleet-approval'; 
    const VIEW_FLEET_DOCUMENT = 'view-fleet-document'; 

/* Fleet Drivers */
   const FLEET_DRIVER_LOCATION_FILTER = 'fleet-drivers-location-filter';
   const FLEET_DRIVER_OWNER_FILTER =  'fleet-drivers-owner-filter';
    const VIEW_APPROVED_FLEET_DRIVERS = 'view-approved-fleet-drivers';
    const VIEW_PENDING_FLEET_DRIVERS = 'view-pending-fleet-drivers';
    const ADD_FLEET_DRIVERS = 'add-fleet-drivers';
    const EDIT_FLEET_DRIVERS ='edit-fleet-drivers';
    const APPROVE_FLEET_DRIVERS = 'approve-fleet-drivers';
    const DELETE_FLEET_DRIVERS = 'delete-fleet-drivers';
    const VIEW_FLEET_DRIVER_PROFILE = 'view-fleet-driver-profile';

/* Fleet Drivers Document*/
    const FLEET_DRIVER_DOCUMENT_VIEW = 'fleet-driver-document-view';
    const ADD_FLEET_DRIVER_DOCUMENT = 'add-fleet-driver-document';
    const EDIT_FLEET_DRIVER_DOCUMENT = 'edit-fleet-driver-document';
    const DELETE_FLEET_DRIVER_DOCUMENT = 'delete-fleet-driver-document';
    const TOGGLE_FLEET_DRIVER_DOCUMENT = 'toggle-fleet-driver-document';
    

/* trip request view*/
    const TRIP_REQUEST_VIEW = 'trip-request-view';

/* ongoing request view */
    const ONGOING_REQUEST_VIEW = 'ongoing-request-view';

/* dispatch monitor */
    const DISPATCH_MONITOR_VIEW = 'dispatch-monitor-view';

/* delivery req view*/
    const MANAGE_DELIVERY_REQUEST = 'manage-delivery-request';
    const DELIVERY_REQUEST_VIEW = 'delivery-request-view';
    const SCHEDULE_DELIVERY_REQUEST_VIEW = 'schedule-delivery-request-view';
    const CANCELLED_DELIVERY_REQUEST_VIEW = 'cancelled-delivery-request-view';

 /* business settings*/
    const BUSINESS_SETTINGS = 'manage-business-settings';
    const GENERAL_SETTINGS_VIEW = 'general-settings-view';
    const TRANSPORT_RIDE_SETTINGS_VIEW = 'transport-ride-settings-view';
    const BID_RIDE_SETTINGS_VIEW = 'bid-ride-settings-view';
    const CUSTOMIZATION_SETTINGS_VIEW = 'customization-settings-view';
    const PEAK_ZONE_SETTINGS_VIEW = 'peak-zone-settings-view';
    const PEAK_ZONE_VIEW = 'peak-zone-view';
    const PEAK_ZONE_MAP_VIEW = 'peak-zone-map-view';
    const TOGGLE_PEAK_ZONE = 'peak-zone-toggle';
    const DELETE_PEAK_ZONE = 'delete-peak-zone';

 /* app settings*/
 const APP_SETTINGS = 'manage-app-settings';
 const WALLET_SETTINGS_VIEW = 'wallet-settings-view';
 const TIP_SETTINGS_VIEW = 'tip-settings-view';
 const REFERRAL_SETTINGS_VIEW = 'referral-settings-view';   
 const ONBOARDING_SCREEN_SETTINGS_VIEW = 'onboarding-screen-settings-view';  
 const TOGGLE_ONBOARDING = 'toggle_onboarding';
 const EDIT_ONBOARDING = 'edit_onboarding';
 
 
    //Country
    const MANAGE_COUNTRY = 'manage-country';
    const DELETE_COUNTRY = 'delete-country';
    const EDIT_COUNTRY = 'edit-country';
    const ADD_COUNTRY = 'add-country';
    const TOGGLE_COUNTRY = 'toggle-country';
 
/* third-party settings*/
const THIRD_PARTY_SETTINGS = 'manage-third-party-settings';
const PAYMENT_GATEWAY_SETTINGS_VIEW = 'payment-gateway-settings-view';
const SMS_GATEWAY_SETTINGS_VIEW = 'sms-gateway-settings-view';   
const FIREBASE_SETTINGS_VIEW = 'firebase-settings-view'; 
const MAP_SETTINGS_VIEW = 'map-settings-view';
const MAIL_CONFIGURATION_VIEW = 'mail-configuration-view';
const MAP_SHOW_SETTING = 'map-show-setting';
const OSM_MAP_SETTING = 'osm-map-setting';
// const MAP_APIS_VIEW = 'map-apis-view';   
const RECAPTCHA_VIEW = 'recaptcha-view'; 
const INVOICE_CONFIGURATION_VIEW = 'invoice-configuration-view'; 
const NOTIFICATION_CHANNEL_VIEW = 'notification-channel-view';
// cms landing website
const CMS_LANDING_WEBSITE = 'cms-landing-website';

/* header-footer */
    const HEADER_FOOTER = 'header_footer';
    const ADD_HEADER_FOOTER = 'add_header_footer';
    const EDIT_HEADER_FOOTER = 'edit_header_footer';
    const DELETE_HEADER_FOOTER = 'delete_header_footer';

/* landing home */
const LANDING_HOME = 'landing_home';
const ADD_LANDING_HOME = 'add_landing_home';
const EDIT_LANDING_HOME = 'edit_landing_home';
const DELETE_LANDING_HOME = 'delete_landing_home';  

/* landing aboutus */
const LANDING_ABOUTUS = 'landing_aboutus';
const ADD_LANDING_ABOUTUS = 'add_landing_aboutus';
const EDIT_LANDING_ABOUTUS = 'edit_landing_aboutus';
const DELETE_LANDING_ABOUTUS = 'delete_landing_aboutus';  

/* landing driver */
const LANDING_DRIVER = 'landing_driver';
const ADD_LANDING_DRIVER = 'add_landing_driver';
const EDIT_LANDING_DRIVER = 'edit_landing_driver';
const DELETE_LANDING_DRIVER = 'delete_landing_driver';   

/* landing user */
const LANDING_USER = 'landing_user';
const ADD_LANDING_USER = 'add_landing_user';
const EDIT_LANDING_USER = 'edit_landing_user';
const DELETE_LANDING_USER = 'delete_landing_user';  

/* landing contact */
const LANDING_CONTACT = 'landing_contact';
const ADD_LANDING_CONTACT = 'add_landing_contact';
const EDIT_LANDING_CONTACT = 'edit_landing_contact';
const DELETE_LANDING_CONTACT = 'delete_landing_contact';  


/* landing quicklinks */
const LANDING_QUICKLINKS = 'landing_quicklinks';
const ADD_LANDING_QUICKLINKS = 'add_landing_quicklinks';
const EDIT_LANDING_QUICKLINKS = 'edit_landing_quicklinks';
const DELETE_LANDING_QUICKLINKS = 'delete_landing_quicklinks'; 


// masters
const MASTERS = 'masters';


/* languages */
const LANGUAGES = 'languages';
const ADD_LANGUAGES = 'add_languages';
const DELETE_LANGUAGES = 'delete_languages';
const BROWSE_LANGUAGES = 'browse_languages'; 

/* banner image */
const BANNER_IMAGE = 'banner_image';
const ADD_BANNER_IMAGE = 'add_banner_image';
const EDIT_BANNER_IMAGE = 'edit_banner_image';
const DELETE_BANNER_IMAGE = 'delete_banner_image';
const TOGGLE_BANNER_IMAGE = 'toggle_banner_image';

/* announcement  */
const MANAGE_ANNOUNCEMENT = 'manage-announcement';
const ADD_ANNOUNCEMENT = 'add-announcement';
const DELETE_ANNOUNCEMENT = 'delete-toggle';
const TOGGLE_ANNOUNCEMENT = 'toggle-toggle';

/* roles */
const ROLES = 'roles';
const CREATE_ROLES = 'create_roles';
const EDIT_ROLES = 'edit_roles';
const PERMISSIONS_ROLES = 'permissions_roles';
const DELETE_ROLES = 'delete_roles';


const DISPATHCER_DASHBOARD = 'dispatcher-dashboard';
const DISPATHCER_DRIVERS = 'dispatcher-drivers';
const DISPATHCER_RIDE = 'dispatcher-ride';
const DISPATHCER_RIDE_REQUEST = 'dispatcher-ride-request';
const DISPATHCER_ONGOING_REQUEST = 'dispatcher-ongoing-request';

const DISPATHCER_RIDE_REQUEST_VIEW = 'dispatcher-ride-request-view';
const DISPATHCER_ONGOING_REQUEST_VIEW = 'dispatcher-ongoing-request-view';

const DISPATHCER_RIDE_REQUEST_ASSIGN = 'dispatcher-ride-request-assign';
const DISPATHCER_ONGOING_REQUEST_ASSIGN = 'dispatcher-ongoing-request-assign';

const DISPATHCER_RIDE_REQUEST_CANCEL = 'dispatcher-ride-request-cancel';
const DISPATHCER_ONGOING_REQUEST_CANCEL = 'dispatcher-ongoing-request-cancel';

const DISPATHCER_SCHEDULED_RIDES = 'dispatcher-scheduled-rides';
const DISPATHCER_REQUEST_ENQUIRY = 'dispatcher-request-enquiry';
const DISPATHCER_REQUEST_ENQUIRY_BOOKING = 'dispatcher-request-enquiry-booking';
const DISPATHCER_REQUEST_ENQUIRY_CANCEL = 'dispatcher-request-enquiry-cancel';
const DISPATHCER_CHAT = 'dispatcher-chat';

    // Ariport Slugs
    const VIEW_AIRPORT = 'view-airport';
    const ADD_AIRPORT = 'Add-Airport';
    const EDIT_AIRPORT = 'Edit-airport';
    const DELETE_AIRPORT = 'Delete-Airport';
    const MAP_VIEW_AIRPORT = 'Map-view-Airport';
    const TOGGLE_AIRPORT = 'Toggle-Airport';

    // Web Booking Slugs
    const WEB_CREATE_BOOKING = 'web-create-booking';
    const VIEW_WEB_PROFILE = 'view-web-profile';
    const VIEW_WEB_HISTORY = 'view-web-history';
    const VIEW_WEB_HISTORY_DETAIL = 'view-web-history-detail';
    const VIEW_WEB_SUPPORT = 'view-web-support';
    const CREATE_WEB_SUPPORT_TICKET = 'create-web-support-ticket';
    const VIEW_WEB_SUPPORT_TICKET_DETAIL = 'view-web-support-ticket-detail';


    // App Modules
    const APP_MODULES_VIEW = 'app_modules_view';
    const ADD_APP_MODULES = 'add_app_modules';
    const TOGGLE_APP_MODULES = 'toggle_app_modules';
    const EDIT_APP_MODULES = 'edit_app_modules';
    const DELETE_APP_MODULES = 'delete_app_modules';

    /* preference */
    const PREFERENCE_VIEW = 'preference_view';
    const CREATE_PREFERENCE = 'create_preference';
    const EDIT_PREFERENCE = 'edit_preference';
    const TOGGLE_PREFERENCE = 'toggle_preference';
    const DELETE_PREFERENCE = 'delete_preference';

    /* user bulk upload */
    const BULK_UPLOAD = 'bulk_upload';
    const UPLOAD_BULK_FILE = 'upload_bulk_file';
    const DOWNLOAD_BULK_FILE = 'download_bulk_file';
    const REUPLOAD_BULK_FILE = 'reupload_bulk_file';

    /* driver bulk upload */
    const DRIVER_BULK_UPLOAD = 'driver_bulk_upload';
    const DRIVER_UPLOAD_BULK_FILE = 'driver_upload_bulk_file';
    const DRIVER_DOWNLOAD_BULK_FILE = 'driver_download_bulk_file';
    const DRIVER_REUPLOAD_BULK_FILE = 'driver_reupload_bulk_file';

    // addons
    const ADDONS = 'addons';
    const DISPATCHER_ADDONS = 'dispathcer_addons';
    const AGENT_ADDONS = 'agent_addons';

    const OWNER_BOOKING = 'owner-booking';


    // agent
    const AGENT_DASHBOARD = 'agent-dashboard';
    const AGENT_RIDE = 'agent-ride';
    const AGENT_RIDE_REQUEST = 'agent-ride-request';
    const AGENT_ONGOING_REQUEST = 'agent-ongoing-request';

    const AGENT_RIDE_REQUEST_VIEW = 'agent-ride-request-view';
    const AGENT_ONGOING_REQUEST_VIEW = 'agent-ongoing-request-view';

    const AGENT_RIDE_REQUEST_ASSIGN = 'agent-ride-request-assign';
    const AGENT_ONGOING_REQUEST_ASSIGN = 'agent-ongoing-request-assign';

    const AGENT_RIDE_REQUEST_CANCEL = 'agent-ride-request-cancel';
    const AGENT_ONGOING_REQUEST_CANCEL = 'agent-ongoing-request-cancel';

    const AGENT_SCHEDULED_RIDES = 'agent-scheduled-rides';
    const AGENT_REQUEST_ENQUIRY = 'agent-request-enquiry';
    const AGENT_REQUEST_ENQUIRY_BOOKING = 'agent-request-enquiry-booking';
    const AGENT_REQUEST_ENQUIRY_CANCEL = 'agent-request-enquiry-cancel';
    const AGENT_CHAT = 'agent-chat';
    const AGENT_WALLET = 'agent-wallet';

    /* Manage Franchise Details */ 
    const MANAGE_FRANCHISE_DETAIL = 'manage-franchise-detail';
    const ADD_FRANCHISE_DETAIL = 'add-franchise-detail';
    const EDIT_FRANCHISE_DETAIL = 'edit-franchise-detail';
    const DELETE_FRANCHISE_DETAIL = 'delete-franchise-detail';
    const TOGGLE_FRANCHISE_DETAIL_STATUS = 'toggle-franchise-detail';
    const EDIT_PASSWORD_FRANCHISE_DETAIL = 'edit-password-franchise-detail';

/* Manage Franchise Owner */ 
    const FRANCHISE_OWNER_MANAGEMENT = 'franchise-owner-management';
    const MANAGE_FRANCHISE_OWNER = 'manage-franchise-owner';
    const ADD_FRANCHISE_OWNER = 'add-franchise-owner';
    const EDIT_FRANCHISE_OWNER = 'edit-franchise-owner';
    const DELETE_FRANCHISE_OWNER = 'delete-franchise-owner';
    const TOGGLE_FRANCHISE_OWNER_STATUS = 'toggle-franchise-owner';
    const VIEW_FRANCHISE_OWNER_DOCUMENT = 'view-franchise-owner-document';
    const VIEW_FRANCHISE_OWNER_PROFILE = 'view-franchise-owner-profile';

// Manage Franchise Owner Needed Doc
    const MANAGE_FRANCHISE_OWNER_NEEDED_DOC = 'manage-franchise-owner-needed-document';
    const ADD_FRANCHISE_OWNER_NEEEDED_DOC = 'add-franchise-owner-needed-document';
    const EDIT_FRANCHISE_OWNER_NEEEDED_DOC = 'edit-franchise-owner-needed-document';
    const DELETE_FRANCHISE_OWNER_NEEEDED_DOC = 'delete-franchise-owner-needed-document';
    const TOGGLE_FRANCHISE_OWNER_NEEEDED_DOC = 'toggle-franchise-owner-needed-document';

    // manage Franchise Drivers
    const VIEW_FRANCHISE_PENDING_DRIVERS = 'view-franchise-pending-drivers';
    const VIEW_FRANCHISE_APPROVED_DRIVERS = 'view-franchise-approved-drivers';
    const ADD_FRANCHISE_DRIVER= 'add-franchise-driver';
    const EDIT_FRANCHISE_DRIVER = 'edit-franchise-driver';
    const DELETE_FRANCHISE_DRIVER = 'delete-franchise-driver';
    const VIEW_FRANCHISE_DRIVER_PROFILE= 'view-franchise-driver-profile';
    const FRANCHISE_DRIVER_APPROVAL = 'franchise-driver-approval';
    const FRANCHISE_DRIVER_DISAPPROVAL = 'franchise-driver-disapproval';
    const FRANCHISE_DRIVER_UPLOAD_DOCUMENTS = 'franchise-driver-upload-documents';
    const MANAGE_FRANCHISE_DRIVERS = 'manage-franchise-drivers';

    const FRANCHISE_WALLET = 'franchise-wallet';
    const FRANCHISE_WITHDRAWAL_REQUEST = 'franchise-withdrawal-request';
    const WALLET_PAYMENT = 'wallet-payment';


//franchise promo
    const MANAGE_FRANCHISE_PROMO = 'manage-franchise-promo';
    const ADD_FRANCHISE_PROMO = 'add-franchise-promo';
    const EDIT_FRANCHISE_PROMO = 'edit-franchise-promo';
    const TOGGLE_FRANCHISE_PROMO = 'toggle-franchise-promo';
    const DELETE_FRANCHISE_PROMO = 'delete-franchise-promo';
    const VIEW_FRANCHISE_PROMO = 'view-franchise-promo';
    const FRANCHISE_WITHDRAWAL = 'withdrawal-franchise';
    const FRANCHISE_OWNER_REPORT= 'franchise-owner-report';

    const FRANCHISE_ADDONS = 'franchise_addons';

// Franchiser Referral Settings
    const FRANCHISER_REFERRAL_SETTINGS_VIEW = 'franchiser-referral-settings-view';
    const FRANCHISER_REFERRAL_TRACKING_VIEW = 'franchiser-referral-tracking-view';
//single landing page

   const SINGLE_LANDING_HOME = 'single_landing_page';
   const ADD_SINGLE_LANDING_HOME = 'add_single_landing_page';
   const EDIT_SINGLE_LANDING_HOME = 'edit_single_landing_page';
   const DELETE_SINGLE_LANDING_HOME = 'delete_single_landing_page';

   
/* single landing page header-footer */
    const SINGLE_HEADER_FOOTER = 'single_header_footer';
    const SINGLE_ADD_HEADER_FOOTER = 'single_add_header_footer';
    const SINGLE_EDIT_HEADER_FOOTER = 'single_edit_header_footer';
    const SINGLE_DELETE_HEADER_FOOTER = 'single_delete_header_footer';

// Manage Driver Needed Doc
    const USER_APPROVAL = 'user-approval';
    CONST USER_DISAPPROVAL = 'user-disapproval';
    const USER_UPLOAD_DOCUMENTS = 'user-upload-documents';
    const VIEW_USER_DOCUMENT = 'view-user-document';
    const MANAGE_USER_NEEDED_DOC = 'manage-user-needed-document';
    const ADD_USER_NEEEDED_DOC = 'add-user-needed-document';
    const EDIT_USER_NEEEDED_DOC = 'edit-user-needed-document';
    const DELETE_USER_NEEEDED_DOC = 'delete-user-needed-document';
    const TOGGLE_USER_NEEEDED_DOC = 'toggle-user-needed-document';   


    const DISPATCHER_DELIVERY_REQUEST_VIEW = 'dispatcher-delivery-request';
    const AGENT_DELIVERY_REQUEST_VIEW = 'agent-delivery-request';
    const OPEN_AI_SETUP = 'open-ai-setup';
    const SOCIAL_AUTH_SETTINGS = 'social-auth-settings';

    // WhatsApp Booking Agent addon
    const WHATSAPP = 'whatsapp';
    const WHATSAPP_CONFIGURATION = 'whatsapp_configuration';
    const WHATSAPP_SESSIONS = 'whatsapp_sessions';
    const WHATSAPP_CONVERSATIONS = 'whatsapp_conversations';
    const WHATSAPP_MESSAGE_LOGS = 'whatsapp_message_logs';
    const WHATSAPP_TEMPLATES = 'whatsapp_templates';
    const WHATSAPP_REPORTS = 'whatsapp_reports';
    const WHATSAPP_FLOW_EDITOR = 'whatsapp_flow_editor';
    const WHATSAPP_ADDONS = 'whatsapp_addons';

    //popular cities
    const VIEW_POPULAR_CITIES = 'view-popular-cities';
    const DELETE_POPULAR_CITIES = 'delete-popular-cities';
    const EDIT_POPULAR_CITIES = 'edit-popular-cities';
    const ADD_POPULAR_CITIES = 'add-popular-cities';
    const TOGGLE_POPULAR_CITIES = 'toggle-popular-cities';
}

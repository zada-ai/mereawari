import { initializeTestEnvironment, assertSucceeds, assertFails } from '@firebase/rules-unit-testing';
import fs from 'node:fs';
const env = await initializeTestEnvironment({ projectId: 'demo-restart', database: { host: '127.0.0.1', port: 9423, rules: fs.readFileSync(new URL('../../public/push-configurations/firebase-realtime.rules.json', import.meta.url), 'utf8') } });

await env.withSecurityRulesDisabled(async (ctx) => {
  const db = ctx.database();
  await db.ref().set({
    requests: { r1: { user_id: 5, driver_id: 9, owner_id: 3, polyline: 'x', service_location_id: 'sl' }, r2: { user_id: 6, driver_id: 10, owner_id: 4 }, r3: { user_id: 5 }, r4: { user_id: 8, driver_id: 11, owner_id: 3 }, r5: { user_id: 5, driver_id: 12, owner_id: 3 } },
    drivers: { driver_9: { l: [1,2], g: 'abc', is_active: 1, ownerid: '3' }, driver_10: { l: [3,4], g: 'abd', is_active: 1, ownerid: '4' } },
    'request-meta': { r1: { driver_id: 9, user_id: 5 }, r2: { driver_id: 10, user_id: 6 } },
    'bid-meta': { r1: { g: 'abc' }, r2: { g: 'abd' } },
    conversation: { c1: { account_id: 105, message: 'hi' }, c2: { account_id: 106, message: 'yo' } },
    SOS: { r1: { is_user: 1 } }, users: { user_5: { a: 1 } }, owners: { owner_3: { a: 1 } },
    'admin-notification': { n1: { read: false } }, 'peak-zones': { pz1: { a: 1 } }, call_FB_OTP: true,
    user_android_version: '1.0', 'food-store-orders': { 7: { o: 1 }, 8: { o: 2 } }, 'grocery-store-orders': { 7: { o: 1 } }, 'pharmacy-store-stats': { 7: { o: 1 } },
    'ecommerce-store-orders': { 7: { o: 1 } }, 'ecommerce-store-stats': { 7: { o: 1 } }, 'ecommerce-customer-orders': { 5: { o1: { status: 'processing' } }, 6: { o2: { status: 'packed' } } },
  });
});

const anon = env.unauthenticatedContext().database();
const rider5 = env.authenticatedContext('restart_user_5', { account_id: 105, rider_id: 5, role: 'user', staff: false }).database();
const rider6 = env.authenticatedContext('restart_user_6', { account_id: 106, rider_id: 6, role: 'user', staff: false }).database();
const driver9 = env.authenticatedContext('restart_user_109', { account_id: 109, driver_id: 9, driver_key: 'driver_9', role: 'driver', staff: false }).database();
const driver10 = env.authenticatedContext('restart_user_110', { account_id: 110, driver_id: 10, driver_key: 'driver_10', role: 'driver', staff: false }).database();
const owner3 = env.authenticatedContext('restart_user_120', { account_id: 120, owner_id: 3, role: 'owner', staff: false }).database();
const staff = env.authenticatedContext('restart_user_1', { account_id: 1, role: 'super-admin', staff: true }).database();
const store = env.authenticatedContext('food_store_user_2', { store_id: 7, store_portal: true }).database();
const stranger = env.authenticatedContext('someone', {}).database(); // signed in to Firebase but no app identity (e.g. a self-made anonymous account)

let pass = 0, fail = 0; const failures = [];
async function check(name, expectOk, op) {
  try { await (expectOk ? assertSucceeds(op()) : assertFails(op())); pass++; }
  catch (e) { fail++; failures.push(name); console.log('FAIL -', name); }
}
const R = (db, p) => () => db.ref(p).get();
const U = (db, p, v) => () => db.ref(p).update(v);
const S = (db, p, v) => () => db.ref(p).set(v);

// ---------- anonymous / strangers: the attack the old rules allowed
for (const [label, db] of [['anonymous', anon], ['signed-in stranger (no app claims)', stranger]]) {
  for (const p of ['drivers', 'requests/r1', 'requests', 'request-meta', 'request-meta/r1', 'bid-meta', 'SOS', 'users', 'owners', 'admin-notification', 'conversation/c1', 'peak-zones', 'user_android_version', 'food-store-orders/7'])
    await check(`${label} cannot READ ${p}`, false, R(db, p));
  await check(`${label} cannot WRITE drivers/driver_9`, false, U(db, 'drivers/driver_9', { l: [0,0] }));
  await check(`${label} cannot WRITE requests/r1`, false, U(db, 'requests/r1', { is_cancelled: true }));
  await check(`${label} cannot DELETE requests/r1`, false, () => db.ref('requests/r1').remove());
  await check(`${label} cannot WRITE root`, false, S(db, 'hack', 1));
  await check(`${label} cannot WRITE call_FB_OTP`, false, S(db, 'call_FB_OTP', false));
}
await check('anonymous may read the call_FB_OTP switch (needed before login)', true, R(anon, 'call_FB_OTP'));

// ---------- rider 5
await check('rider reads own ride', true, R(rider5, 'requests/r1'));
await check('rider cannot read another rider ride', false, R(rider6, 'requests/r1'));
await check('rider cannot read all rides', false, R(rider5, 'requests'));
await check('rider updates own ride (cancel / tip / payment)', true, U(rider5, 'requests/r1', { cancelled_by_user: true, driver_tips: 5, payment_method: 'cash' }));
await check("rider cannot touch another rider's ride", false, U(rider5, 'requests/r2', { cancelled_by_user: true }));
await check('rider cannot change driver_id of a ride', false, U(rider5, 'requests/r1', { driver_id: 10 }));
await check('rider cannot set driver_id on a ride that has none', false, U(rider5, 'requests/r3', { driver_id: 9 }));
await check('rider cannot change user_id of a ride', false, U(rider5, 'requests/r1', { user_id: 6 }));
await check('rider cannot create a ride node', false, S(rider5, 'requests/new', { user_id: 5 }));
await check('rider lists nearby drivers (geo query)', true, () => rider5.ref('drivers').orderByChild('g').startAt('a').endAt('b').get());
await check('rider cannot write a driver node', false, U(rider5, 'drivers/driver_9', { is_active: 0 }));
await check('rider reads own request-meta', true, R(rider5, 'request-meta/r1'));
await check("rider cannot read another's request-meta", false, R(rider5, 'request-meta/r2'));
await check('rider lists own request-meta by user_id', true, () => rider5.ref('request-meta').orderByChild('user_id').equalTo(5).get());
await check("rider cannot list request-meta of user 6", false, () => rider5.ref('request-meta').orderByChild('user_id').equalTo(6).get());
await check('rider cannot list ALL request-meta', false, R(rider5, 'request-meta'));
await check('rider reads + updates own bid-meta', true, R(rider5, 'bid-meta/r1'));
await check('rider updates own bid price', true, U(rider5, 'bid-meta/r1', { price: 10 }));
await check("rider cannot read another's bid-meta", false, R(rider5, 'bid-meta/r2'));
await check('rider cannot list all bid-meta', false, R(rider5, 'bid-meta'));
await check('rider rejects a driver bid on own ride', true, U(rider5, 'bid-meta/r1/drivers/driver_9', { is_rejected: 1 }));
await check('rider raises SOS for own ride', true, U(rider5, 'SOS/r1', { is_user: 1, req_id: 'r1' }));
await check('rider cannot raise SOS for another ride', false, U(rider5, 'SOS/r2', { is_user: 1 }));
await check('rider cannot read SOS', false, R(rider5, 'SOS/r1'));
await check('rider reads own support conversation', true, R(rider5, 'conversation/c1'));
await check("rider cannot read another's conversation", false, R(rider5, 'conversation/c2'));
await check('rider cannot read users / owners / admin-notification', false, R(rider5, 'users'));
await check('rider cannot read peak-zones? (drivers only? riders are app users)', true, R(rider5, 'peak-zones'));

// ---------- driver 9
await check('driver writes own node (location / availability)', true, U(driver9, 'drivers/driver_9', { l: [9,9], is_available: true, updated_at: 1 }));
await check("driver cannot write another driver's node", false, U(driver9, 'drivers/driver_10', { l: [0,0] }));
await check('driver reads own assigned ride', true, R(driver9, 'requests/r1'));
await check("driver cannot read another driver's ride", false, R(driver9, 'requests/r2'));
await check('driver cannot read a ride without driver_id', false, R(driver9, 'requests/r3'));
await check('driver updates progress on own ride', true, U(driver9, 'requests/r1', { trip_arrived: '1', modified_by_driver: 1 }));
await check("driver cannot update another driver's ride", false, U(driver9, 'requests/r2', { trip_start: 1 }));
await check('driver cannot reassign a ride (driver_id)', false, U(driver9, 'requests/r1', { driver_id: 9 }));
await check('driver raises SOS on own ride', true, U(driver9, 'SOS/r1', { is_driver: 1 }));
await check('driver can delete own finished ride node', true, () => driver9.ref('requests/r1').remove());
await check('driver listens to own offers (request-meta by driver_id)', true, () => driver9.ref('request-meta').orderByChild('driver_id').equalTo(9).get());
await check("driver cannot listen to another driver's offers", false, () => driver9.ref('request-meta').orderByChild('driver_id').equalTo(10).get());
await check('driver cannot list ALL request-meta', false, R(driver9, 'request-meta'));
await check('driver lists open bids by geohash', true, () => driver9.ref('bid-meta').orderByChild('g').startAt('a').endAt('z').get());
await check('driver places own bid', true, U(driver9, 'bid-meta/r1/drivers/driver_9', { bid_time: 1, driver_id: 9 }));
await check("driver cannot write another driver's bid", false, U(driver9, 'bid-meta/r1/drivers/driver_10', { bid_time: 1 }));
await check("driver cannot overwrite the rider's bid-meta", false, U(driver9, 'bid-meta/r1', { price: 1 }));
await check('driver reads peak-zones', true, R(driver9, 'peak-zones'));
await check('driver lists own fleet (ownerid query)', true, () => driver9.ref('drivers').orderByChild('ownerid').equalTo('3').get());
await check('driver cannot read users / admin-notification', false, R(driver9, 'admin-notification'));

// ---------- fleet owner 3 (owner app / owner web panel)
await check("owner reads a ride of its own driver", true, R(owner3, 'requests/r4'));
await check("owner cannot read another fleet's ride", false, R(owner3, 'requests/r2'));
await check("owner cannot read a ride without owner_id", false, R(owner3, 'requests/r3'));
await check("owner updates a ride of its own fleet", true, U(owner3, 'requests/r4', { is_cancelled: true }));
await check("owner cannot update another fleet's ride", false, U(owner3, 'requests/r2', { is_cancelled: true }));
await check("owner cannot claim a ride by writing owner_id", false, U(owner3, 'requests/r3', { owner_id: 3 }));
await check("owner cannot rewrite owner_id on a ride it can access", false, U(owner3, 'requests/r4', { owner_id: 4 }));
await check("rider cannot write owner_id on own ride (r5, a live ride of user 5)", false, U(rider5, 'requests/r5', { owner_id: 5 }));
await check("owner lists the fleet (drivers by ownerid)", true, () => owner3.ref('drivers').orderByChild('ownerid').equalTo('3').get());
await check("owner cannot write a driver node", false, U(owner3, 'drivers/driver_9', { is_active: 0 }));
await check("owner cannot read users / admin-notification", false, R(owner3, 'admin-notification'));
await check("owner cannot list all rides", false, R(owner3, 'requests'));

// ---------- staff (admin / dispatcher panels)
for (const p of ['drivers', 'requests/r1', 'requests', 'request-meta', 'bid-meta', 'SOS', 'users', 'owners', 'admin-notification', 'conversation/c1', 'peak-zones'])
  await check(`staff reads ${p}`, true, R(staff, p));
await check('staff marks notification read', true, U(staff, 'admin-notification/n1', { read: true }));
await check('staff can update a ride', true, U(staff, 'requests/r2', { is_cancelled: true }));
await check('staff cannot write users (server only)', false, U(staff, 'users/user_5', { a: 2 }));

// ---------- food store portal (existing behaviour must keep working)
await check('store reads its own orders', true, R(store, 'food-store-orders/7'));
await check('store cannot read another store', false, R(store, 'food-store-orders/8'));
await check('store cannot read rides', false, R(store, 'requests/r2'));
await check('grocery/pharmacy store reads its own data', true, R(store, 'grocery-store-orders/7'));
await check('pharmacy store data of another store is denied', false, R(env.authenticatedContext('s9', { store_id: 9 }).database(), 'pharmacy-store-stats/7'));
await check('store cannot write its orders', false, U(store, 'food-store-orders/7', { o: 9 }));

// ---------- marketplace: seller feed and the customer's own order feed
await check('seller reads its own marketplace orders and stats', true, R(store, 'ecommerce-store-orders/7'));
await check('seller cannot read another seller', false, R(env.authenticatedContext('s9', { store_id: 9 }).database(), 'ecommerce-store-orders/7'));
await check('seller cannot write its marketplace orders', false, U(store, 'ecommerce-store-orders/7', { o: 9 }));
await check('customer reads their own marketplace orders', true, R(rider5, 'ecommerce-customer-orders/5'));
await check('customer reads one of their orders', true, R(rider5, 'ecommerce-customer-orders/5/o1'));
await check("customer cannot read another customer's orders", false, R(rider5, 'ecommerce-customer-orders/6'));
await check('customer cannot write their feed', false, S(rider5, 'ecommerce-customer-orders/5/o1/status', 'packed'));
await check('a seller cannot read customer feeds', false, R(store, 'ecommerce-customer-orders/5'));
await check('a driver cannot read customer feeds', false, R(driver9, 'ecommerce-customer-orders/5'));
await check('anonymous cannot read customer feeds', false, R(anon, 'ecommerce-customer-orders/5'));
await check('a stranger cannot list all customer feeds', false, R(rider5, 'ecommerce-customer-orders'));

console.log(`\n${pass}/${pass + fail} rule checks passed`);
await env.cleanup();
process.exit(fail ? 1 : 0);

import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
import vm from "node:vm";

const source = await readFile(
  new URL("../../assets/js/frontend/maradigma-booking-modal.js", import.meta.url),
  "utf8"
);

const DATE = "2099-06-10";

/** A booking window without a page: real logic, recorded requests. */
function createModal({ boat = {}, form = {}, respond = () => ({}) } = {}) {
  const store = new Map();
  const document = {
    readyState: "loading",
    addEventListener() {},
    documentElement: { lang: "en", getAttribute: () => "en" },
  };
  const window = {
    location: { href: "https://example.invalid/", origin: "https://example.invalid" },
    MaradigmaConfig: {},
    crypto: globalThis.crypto,
    sessionStorage: { getItem: (key) => store.get(key) ?? null, setItem: (key, value) => store.set(key, value) },
  };
  const context = vm.createContext({
    URL, URLSearchParams, Uint8Array, AbortController, console, document, window,
    navigator: { language: "en" }, setTimeout, clearTimeout,
  });
  vm.runInContext(source, context);

  const requests = [];
  const request = async (url, payload) => {
    requests.push({ url, payload: payload && JSON.parse(JSON.stringify(payload)) });
    return respond(url, payload);
  };

  return Object.assign(Object.create(window.MaradigmaBookingModal.prototype), {
    requests,
    cfg: {
      boatId: "10", lang: "en", showPromoCode: true, showChildrenIncluded: true, calendarSelectionMode: "range",
      priceOnBookingEndpoint: "/price", ticketDeparturesEndpoint: "/departures", ticketQuoteEndpoint: "/ticket-quote",
    },
    globalCfg: {},
    i18n: { locale: "en-GB" },
    api: { postJson: request, getJson: (url) => request(url) },
    state: {
      currentStep: 1,
      quote: null,
      uuid_shop_cart: "",
      boat_data: { id_group: 2, checkin_schedule: "10:00", checkout_schedule: "18:00", ...boat },
      form: { date_start: DATE, date_end: DATE, people: 2, additionals_selected: {}, ...form },
    },
    _setNavigationBusy() {},
    _showErrorAndScroll(message) { this.shown = message; },
    _showFieldErrorAndScroll(selector, message) { this.shownAt = selector; this.shown = message; },
  });
}

const plain = (value) => JSON.parse(JSON.stringify(value));
const range = (fields) => ({ type_price: "range", date_start: "2099-01-01", date_end: "2099-12-31", total_price: "900.00", ...fields });
const priced = (fields = {}) => ({ status: "success", data: { currency: "EUR", availability: { is_available: true }, ...fields } });

// ── Discounts ──────────────────────────────────

test("applies a code to the price and to the booking, and lets the customer remove it", async () => {
  const modal = createModal({
    respond: (_url, payload) => priced(payload.discount_code ? { discount: { code: "SUMMER", discount_percent_gi: "10", discount_gi: "90" } } : {}),
  });
  modal.state.discount = { input: " SUMMER ", error: "", busy: false };

  await modal._applyDiscountCode();
  assert.equal(modal.requests[0].payload.discount_code, "SUMMER");
  assert.equal(modal._buildBookingOnlinePayload(3, "").discount_code, "SUMMER");

  const html = modal._renderDiscountBlock();
  assert.match(html, /<strong>SUMMER<\/strong>/);
  assert.match(html, /10% · −€90\.00/);
  assert.match(html, /data-md-action="discount-remove"/);

  await modal._changeDiscountCode("");
  assert.equal("discount_code" in modal._buildBookingOnlinePayload(3, ""), false);
  assert.match(modal._renderDiscountBlock(), /data-md-discount-input/);
});

test("a refused code keeps the previous price and shows the API reason", async () => {
  const modal = createModal({
    respond: (_url, payload) => payload.discount_code ? { status: "error", message: "Not for these dates" } : priced(),
  });
  modal.state.quote = priced({ previous: true });
  modal.state.discount = { input: "BAD", error: "", busy: false };

  await modal._applyDiscountCode();

  assert.equal(modal.state.form.discount_code, "");
  assert.equal(modal.state.discount.input, "BAD");
  assert.equal(modal.state.quote.data.previous, true);
  assert.match(modal._renderDiscountBlock(), /role="alert">Not for these dates</);
});

test("a code that stops applying after a change is dropped and the booking is priced without it", async () => {
  const modal = createModal({
    form: { discount_code: "JUNE" },
    respond: (_url, payload) => payload.discount_code ? { status: "error", message: "Only in June" } : priced({ full: true }),
  });

  const data = await modal._requestQuoteOrDropDiscount(modal._buildPriceOnBookingPayload(10, DATE, DATE));

  assert.equal(data.data.full, true);
  assert.equal(modal.state.form.discount_code, "");
  assert.equal(modal.state.discount.error, "Only in June");
});

test("an error without relation to the code does not remove it", async () => {
  const modal = createModal({ form: { discount_code: "JUNE" }, respond: () => ({ status: "error", message: "No price" }) });

  await assert.rejects(modal._requestQuoteOrDropDiscount(modal._buildPriceOnBookingPayload(10, DATE, DATE)), /No price/);

  assert.equal(modal.state.form.discount_code, "JUNE");
});

test("a date without price removes the price of the previous one", async () => {
  const modal = createModal({ respond: () => ({ success: false, error: { message: "No price" } }) });
  modal.state.quote = priced({ previous: true });

  await modal._runPriceOnBooking("key", 10, DATE, DATE);

  assert.equal(modal.state.quote, null);
  assert.equal(modal.shown, "No price");
  assert.equal(modal.lastPriceKeyQueued, "");
});

// ── Party and menus ────────────────────────────

const catering = (type = 1) => ({
  id_additional_on_gi: 300, id_optional_service: 22, optional_type: type, name: "Catering", amounts: { base: 10, total: 10 },
  passenger: {
    choice_mode: "menu", applies_to: "child_price", adults: 2, children: 1, days: 1,
    options: [
      { id: 11, name: "Fish", description: "Sea bass", adult_total: "30.00", child_total: "15.00" },
      { id: 12, name: "Vegan", description: null, adult_total: "25.00", child_total: "12.00" },
    ],
  },
});

test("prices the real party and asks for a new price when it changes", () => {
  const modal = createModal({ form: { people: 4, children_included: true, pax_children: 1 } });
  const payload = modal._buildPriceOnBookingPayload(10, DATE, DATE);
  assert.equal(payload.pax, 4);
  assert.equal(payload.pax_children, 1);

  const before = modal._currentPriceKey();
  modal.state.form.people = 5;
  assert.notEqual(modal._currentPriceKey(), before);
});

test("a mandatory menu must be chosen for every passenger before going on", () => {
  const modal = createModal({ form: { people: 3, children_included: true, pax_children: 1 } });
  modal.state.quote = priced({ additionals_available: [catering()] });

  const html = modal._renderExtrasBlock(modal._extractSidebarQuoteData());
  assert.equal((html.match(/data-md-menu-passenger=/g) || []).length, 3);
  assert.match(html, /Fish · €15\.00/);
  assert.match(html, /Sea bass/);
  assert.equal(modal._validateStep.call({ ...modal, __proto__: modal, _clearInlineErrors() {} }, 1), false);

  modal._setMenuChoice(22, "adult:1", 11);
  modal._setMenuChoice(22, "adult:2", 12);
  modal._setMenuChoice(22, "child:1", 11);
  assert.equal(modal._validateMenus(), true);
  assert.deepEqual(plain(modal._buildBookingOnlinePayload(1, "").passenger_choices), {
    22: [
      { type: "adult", position: 1, option: 11 },
      { type: "adult", position: 2, option: 12 },
      { type: "child", position: 1, option: 11 },
    ],
  });

  // Someone leaves: their menu must not travel with the booking.
  modal.state.form.people = 2;
  assert.equal(modal._getPassengerChoicesPayload()[22].length, 2);
});

test("an optional menu only counts once it is selected", () => {
  const modal = createModal();
  modal.state.quote = priced({ additionals_available: [catering(2)] });
  assert.deepEqual(plain(modal._getPassengerChoicesPayload()), {});
  assert.equal(modal._validateMenus(), true);

  modal.state.form.additionals_selected[300] = true;
  assert.equal(modal._validateMenus(), false);
});

test("a menu nobody has chosen yet shows its price, never as free", () => {
  const modal = createModal();
  const extra = {
    id_additional_on_gi: 7, id_optional_service: 23, optional_type: 2, name: "Half board", amounts: { base: 0, total: 0 },
    passenger: { choice_mode: "menu", applies_to: "child_price", options: [
      { id: 1, name: "Fish", adult_total: "22.00", child_total: "13.20" },
      { id: 2, name: "Vegetarian", adult_total: "19.80", child_total: "11.00" },
    ] },
  };
  modal.state.quote = priced({ additionals: [extra], additionals_available: [extra] });
  let shown = modal._extractSidebarQuoteData();
  for (const label of [shown.additionals[0].priceBaseFormatted, shown.additionalsAvailable[0].priceFormatted]) {
    assert.match(label, /19\.80.*22\.00.*per adult/);
  }

  const { passenger, ...free } = extra;
  modal.state.quote = priced({ additionals: [free] });
  shown = modal._extractSidebarQuoteData();
  assert.equal(shown.additionals[0].priceFormatted, "Free");
});

test("the VAT rate is hidden when the amount mixes several", () => {
  const modal = createModal();
  const label = (base, vat, percent = 21) => {
    modal.state.quote = priced({ amounts: { vat_percent: percent, grand_total: { base, vat, total: base + vat } } });
    return modal._extractSidebarQuoteData().vatPercentLabel;
  };
  assert.equal(label(150.62, 31.63), "21%");
  assert.equal(label(57.85, 12.15, 21.0026), "21%", "a rate derived from rounded amounts");
  assert.equal(label(285.25, 53.52), "");
});

// ── By the hour ────────────────────────────────

const hourly = { prices: { range: { 7: range({
  total_price: "0.00",
  hour_rates: [
    { duration_minutes: 120, pax: 0, total_price: "200.00" },
    { duration_minutes: 120, pax: 2, total_price: "150.00" },
    { duration_minutes: 240, pax: 8, total_price: "500.00" },
  ],
}) } } };

test("books by the hour with the price of the party and only free start times", () => {
  const modal = createModal({ boat: {
    ...hourly,
    unavailability_dates_and_timeslots: { dates: [], time_slots: [{ date: DATE, time_start: "12:00", time_end: "14:00", id_time_slot: 0 }] },
  } });

  assert.equal(modal._syncBookingMode(), "hourly");
  assert.deepEqual(plain(modal._getHourlyOptions().map(({ duration, total }) => [duration, total])), [[120, 150]]);
  assert.deepEqual(plain(modal._getHourlyStartTimes(modal._getHourlyOptions()[0])), ["10:00", "14:00", "14:30", "15:00", "15:30", "16:00"]);
  assert.deepEqual(plain(modal._getFlatpickrDisabledDates()), []);
  assert.equal(modal._validateBookingMode(), false);

  modal.state.form.hourly.time_start = "14:30";
  assert.equal(modal._validateBookingMode(), true);

  const quote = modal._buildPriceOnBookingPayload(10, DATE, DATE);
  const booking = modal._buildBookingOnlinePayload(3, "");
  for (const payload of [quote, booking]) {
    assert.equal(payload.reservation_type, "hourly");
    assert.equal(payload.duration_minutes, 120);
    assert.equal(payload.time_start, "14:30");
    assert.equal(payload.time_end, "16:30");
  }
  assert.equal(booking.id_time_slot, null);
});

test("a partly taken day stays closed when it is only rented whole", () => {
  const modal = createModal({ boat: {
    prices: { range: { 7: range({}) } },
    unavailability_dates_and_timeslots: { dates: [], time_slots: [{ date: DATE, time_start: "12:00", time_end: "14:00", id_time_slot: 0 }] },
  } });

  assert.equal(modal._syncBookingMode(), "standard");
  assert.deepEqual(plain(modal._getFlatpickrDisabledDates()), [DATE]);
});

// ── Tickets ────────────────────────────────────

const ticketBoat = { prices: { range: { 9: range({ type_price: "ticketed_departure" }) } } };
const departure = (fields = {}) => ({
  service_date: DATE, id_group: 2, id_group_item: 10, id_departure_template: 5, id_occurrence: null, occurrence_version: 0,
  occurrence_status: null, time_start: "10:00", time_end: "13:00", available_units: 3, is_full: false, configured_pricing_mode: "category",
  ticket_types: [
    { id: 1, name: "Adult", capacity_units: 1, min_quantity: 0, max_quantity: null, unit_total: "50.00", currency: "EUR" },
    { id: 2, name: "Child", capacity_units: 1, min_quantity: 0, max_quantity: null, unit_total: "25.00", currency: "EUR", age_max: 12 },
  ],
  ...fields,
});
const ticketQuote = {
  can_fulfill: true, currency: "EUR", occurrence_version: 4, time_start: "10:00:00", time_end: "13:00:00", pax: 3, pax_children: 1,
  totals: { subtotal: "103.31", vat: "21.69", vat_percent: "21", total: "125.00" },
  lines: [{ name: "Adult", quantity: 2, line_subtotal: "82.64" }, { name: "Child", quantity: 1, line_subtotal: "20.67" }],
};

async function ticketModal(departures, respondQuote = () => ({ success: true, data: ticketQuote })) {
  const modal = createModal({
    boat: ticketBoat,
    form: { discount_code: "SUMMER", additionals_selected: { 300: true } },
    respond: (url) => url.startsWith("/departures") ? { success: true, data: { departures } } : respondQuote(),
  });
  assert.equal(modal._syncBookingMode(), "tickets");
  await modal._refreshTickets();
  return modal;
}

const settle = () => new Promise((resolve) => setTimeout(resolve, 300));

test("sells tickets: departure, places, price and booking", async () => {
  const modal = await ticketModal([departure()]);
  assert.match(modal.requests[0].url, /id_group=2&date_start=2099-06-10&date_end=2099-08-11/);

  modal._setTicketQuantity(1, 2);
  assert.deepEqual(plain(modal._getTicketQuantityOptions(departure(), departure().ticket_types[1])), [1]);
  modal._setTicketQuantity(2, 1);
  await settle();

  assert.equal(modal.requests.length, 2, "one departures request and one quote");
  assert.equal(modal._validateBookingMode(), true);

  const sidebar = modal._renderBookingSidebarCard();
  assert.match(sidebar, /2 × Adult/);
  assert.match(sidebar, /€125\.00/);
  assert.doesNotMatch(sidebar, /md-side__coupon/);

  const booking = plain(modal._buildBookingOnlinePayload(3, ""));
  assert.equal(booking.reservation_type, "ticketed_departure");
  assert.deepEqual(booking.selected_id_additional_services, []);
  assert.equal("discount_code" in booking, false);
  assert.deepEqual([booking.pax, booking.pax_children, booking.time_start, booking.time_end], ["3", "1", "10:00", "13:00"]);
  assert.equal(booking.ticket_selection.occurrence_version, 4);
  assert.deepEqual(booking.ticket_selection.lines, [{ id_ticket_type: 1, quantity: 2 }, { id_ticket_type: 2, quantity: 1 }]);
  assert.match(booking.ticket_selection.idempotency_key, /^[A-Za-z0-9._:-]{16,64}$/);

  // Same tickets, same key; other tickets, another key.
  assert.equal(modal._getTicketSelection().idempotency_key, booking.ticket_selection.idempotency_key);
  modal.state.form.tickets.quantities = { 1: 1 };
  assert.notEqual(modal._getTicketSelection().idempotency_key, booking.ticket_selection.idempotency_key);
  clearTimeout(modal._ticketQuoteTimer);
});

test("the ticket total includes the mandatory extras that will be charged", () => {
  const modal = createModal({ boat: { additional_services: [{ id: 1, id_optional_service: 9, optional_type: 1, name: "Port taxes", total_price: "24.20" }] } });
  const quote = {
    currency: "EUR", totals: { subtotal: "231.40", vat: "48.60", total: "280.00", vat_percent: "21.0026" },
    lines: [{ name: "Group", participants: 6, line_subtotal: "231.40" }],
    booking_totals: {
      total: { base: 243.4, vat: 51.12, total: 294.52, vat_percent: 21.0025 },
      now: { base: 243.4, vat: 51.12, total: 294.52, vat_percent: 21.0025 },
      later: { base: 0, vat: 0, total: 0, vat_percent: 0 },
    },
  };
  modal.state.form.booking_mode = "tickets";
  modal._ticketState().quote = quote;
  modal.state.quote = modal._ticketQuoteAsPrice(quote);

  const sidebar = modal._renderBookingSidebarCard();
  assert.match(sidebar, /Port taxes[\s\S]*€12\.00[\s\S]*VAT \(21%\)[\s\S]*€294\.52/);
  assert.match(modal._getPayButtonText(), /€294\.52/);

  // An extra paid on board is part of the total but not of the online payment.
  quote.booking_totals.now = { base: 231.4, vat: 48.6, total: 280, vat_percent: 21 };
  quote.booking_totals.later = { base: 12, vat: 2.52, total: 14.52, vat_percent: 21 };
  modal.state.quote = modal._ticketQuoteAsPrice(quote);
  assert.match(modal._getPayButtonText(), /€280\.00/);
  assert.match(modal._renderBookingSidebarCard(), /€294\.52[\s\S]*€280\.00[\s\S]*€14\.52/);
});

test("a group ticket is one group with its participants", async () => {
  const modal = await ticketModal([departure({
    configured_pricing_mode: "group", capacity_kind: "groups",
    ticket_types: [{ id: 1, name: "Small", min_quantity: 2, max_quantity: 4, unit_total: "300" }, { id: 2, name: "Big", min_quantity: 5, max_quantity: 9, unit_total: "500" }],
  })]);
  modal._setTicketQuantity(1, 3);
  modal._setTicketQuantity(2, 6);
  clearTimeout(modal._ticketQuoteTimer);

  assert.deepEqual(plain(modal._getTicketLines()), [{ id_ticket_type: 2, quantity: 1, participants: 6 }]);
});

test("a date without departures offers the next ones", async () => {
  const modal = await ticketModal([departure({ is_full: true, available_units: 0 }), departure({ service_date: "2099-06-20" })]);

  assert.match(modal._renderTicketsBlock(), /data-md-date="2099-06-20"/);
  assert.equal(modal._validateBookingMode(), false);
});

test("places taken by someone else reload the departures and explain it", async () => {
  const conflict = Object.assign(new Error("ticket_capacity_insufficient"), { status: 409, data: { error: { code: "ticket_capacity_insufficient" } } });
  const modal = await ticketModal([departure()], () => { throw conflict; });
  modal._setTicketQuantity(1, 2);
  await settle();

  assert.deepEqual(modal.requests.map(({ url }) => url.split("?")[0]), ["/departures", "/ticket-quote", "/departures"]);
  assert.match(modal._renderTicketsBlock(), /role="alert">There are not enough places left/);
  assert.equal(modal._toPublicErrorMessage("ticket_departure_started").includes("ticket_"), false);
});

// ── Cart and payment return ────────────────────

test("a cart is reused for the same booking and replaced after a change", () => {
  const modal = createModal();
  modal._rememberCart("cart-1", modal._buildBookingOnlinePayload(3, ""));
  assert.equal(modal._buildBookingOnlinePayload(3, "").uuid_shop_cart, "cart-1");

  modal.state.form.discount_code = "SUMMER";
  assert.equal(modal._buildBookingOnlinePayload(3, "").uuid_shop_cart, "");
});

test("coming back from a failed payment keeps the code and the hours", () => {
  const modal = createModal({ boat: hourly, form: { discount_code: "SUMMER", booking_mode: "hourly", hourly: { duration: 120, time_start: "10:00" } } });
  modal._saveSelectionDraft("cart-1");

  Object.assign(modal.state.form, { discount_code: "", booking_mode: "standard", hourly: undefined });
  modal._restoreSelectionDraft("cart-1", {}, {});

  assert.equal(modal.state.form.discount_code, "SUMMER");
  assert.deepEqual(plain(modal._getHourlyQuoteFields()), { reservation_type: "hourly", duration_minutes: 120, time_start: "10:00", time_end: "12:00" });
});

test("coming back from a failed payment keeps the extras and menus, also in another tab", () => {
  const modal = createModal();
  modal.wrapper = { setAttribute() {}, getAttribute: () => null };
  modal._syncPaymentDefaultsFromQuote = () => {};
  modal._restoreStateFromShopCart({
    paid: false,
    payload: {
      shop_cart: { uuid: "cart-2", id_group: 2, id_group_item: 10, date_start: DATE, date_end: DATE },
      cart_booking: { pax: 2, pax_children: 0, passenger_choices: { 22: [{ type: "adult", position: "1", option: "11" }] } },
      cart_additional_services: null,
      booking_restore: { selected_id_additional_services: [] },
      cart_summary: { additionals_price_ondates: [
        { id: 300, is_optional: true, is_selected: true },
        { id: 301, is_optional: true, is_selected: false },
        { id: 302, is_optional: false, is_mandatory: true, is_selected: true },
      ] },
    },
  });

  assert.deepEqual(plain(modal.state.form.additionals_selected), { 300: true });
  assert.deepEqual(plain(modal.state.form.passenger_choices), { 22: { "adult:1": 11 } });

  // The first price after coming back already includes the menus.
  modal.state.boat_data.additional_services = [catering(2)];
  assert.deepEqual(plain(modal._getPassengerChoicesPayload()), { 22: [{ type: "adult", position: 1, option: 11 }] });
});

// ── Opening the window ─────────────────────────

test("only the open button opens the window, never a click inside an unfolded panel", () => {
  let onClick = null;
  const document = {
    readyState: "loading",
    querySelectorAll: () => [],
    addEventListener(type, handler) { if (type === "click") onClick = handler; },
  };
  const window = { MaradigmaConfig: {} };
  vm.runInContext(source, vm.createContext({ console, document, window, URL, navigator: {}, setTimeout, clearTimeout }));
  window.MaradigmaBookingModal.boot();

  const element = (attributes, parent = null) => ({
    getAttribute: (name) => attributes[name] ?? null,
    closest(selector) {
      const wanted = selector.replace(/:not\(\[(.+?)\]\)/, "").match(/\[(.+?)\]/)?.[1];
      const excluded = selector.match(/:not\(\[(.+?)\]\)/)?.[1];
      const matches = wanted ? wanted in attributes && !(excluded in attributes) : attributes.class === selector.slice(1);
      return matches ? this : parent?.closest(selector) ?? null;
    },
  });
  const click = (target) => {
    let isStopped = false;
    onClick({ target, preventDefault() {}, stopPropagation() { isStopped = true; } });
    return isStopped;
  };

  let opened = 0;
  const page = element({ class: "md-booking" });
  page.__mdBookingInstance = { handleOpenTrigger(e) { opened++; e.stopPropagation(); } };
  assert.equal(click(element({ "data-md-open": "" }, page)), true);
  assert.equal(opened, 1);

  const portal = element({ class: "md-booking", "data-md-modal-portal": "body" });
  portal.__mdBookingInstance = page.__mdBookingInstance;
  const panel = element({ "data-md-toggle-panel": "promo-code", "data-md-open": "1" }, portal);
  assert.equal(click(element({ "data-md-action": "discount-apply" }, panel)), false, "the click reaches the Apply button");
  assert.equal(opened, 1);
});

test("the boat is requested once more when it fails to load", async () => {
  const modal = createModal();
  const calls = [];
  modal._hydrateBoatOnOpen = async ({ forceRefresh }) => {
    calls.push(forceRefresh);
    if (calls.length === 1) throw new Error("timeout");
  };
  assert.equal(await modal._loadBoat(), true);
  assert.deepEqual(calls, [false, true]);

  modal._hydrateBoatOnOpen = async () => { throw new Error("timeout"); };
  assert.equal(await modal._loadBoat(), false);
});

// ── First date offered ─────────────────────────

const taken = (dates, time_slots = []) => ({ unavailability_dates_and_timeslots: { dates, time_slots } });

/** Opens the window with the boat data arriving from the API, as on a page. */
async function openWindow(boat, form = {}, chosenWhileLoading = {}) {
  const modal = createModal({ form: { date_start: "", date_end: "", ...form } });
  modal.state.boat_data = {};
  modal.datesWhileLoading = null;
  for (const name of ["_setOpenButtonBusy", "_hide", "_clearInlineErrors", "_openModal", "_scrollModalBodyToTop", "render", "schedulePriceOnBooking"]) {
    modal[name] = () => {};
  }
  modal._getCountries = async () => {};
  modal._computeDefaultDateYmdMadrid = () => DATE;
  modal._loadBoat = async () => {
    modal.datesWhileLoading = modal.state.form.date_start;
    Object.assign(modal.state.form, chosenWhileLoading);
    modal.state.boat_data = boat;
    return true;
  };

  await modal.open();
  return modal;
}

const dates = (modal) => [modal.state.form.date_start, modal.state.form.date_end];

test("opens on the first free day and never shows a taken one while loading", async () => {
  const modal = await openWindow(taken(
    [DATE, "2099-06-11"],
    [{ date: "2099-06-12", time_start: "09:00", time_end: "13:00", id_time_slot: 0 }]
  ));

  assert.equal(modal.datesWhileLoading, "");
  assert.deepEqual(dates(modal), ["2099-06-13", "2099-06-13"]);
});

test("opens on the usual day when it is free, and keeps the dates already chosen", async () => {
  assert.deepEqual(dates(await openWindow(taken([]))), [DATE, DATE]);
  assert.deepEqual(
    dates(await openWindow(taken([]), { date_start: "2099-07-01", date_end: "2099-07-03" })),
    ["2099-07-01", "2099-07-03"]
  );
});

test("a day chosen while loading stays only if it was free", async () => {
  const choose = (date) => openWindow(taken([DATE]), {}, { date_start: date, date_end: date });

  assert.deepEqual(dates(await choose(DATE)), ["2099-06-11", "2099-06-11"]);
  assert.deepEqual(dates(await choose("2099-06-20")), ["2099-06-20", "2099-06-20"]);
});

test("skips a day with every schedule taken, not one with a schedule left", async () => {
  const prices = { range: [range({ timeslots: [
    { id: 1, start_time: "10:00:00", duration: 240 },
    { id: 2, start_time: "15:00:00", duration: 240 },
  ] })] };
  const block = (date, id) => ({ date, id_time_slot: id });

  const modal = await openWindow({ prices, ...taken([], [block(DATE, 1), block(DATE, 2), block("2099-06-11", 1)]) });

  assert.deepEqual(dates(modal), ["2099-06-11", "2099-06-11"]);
});

test("opens without a date when the whole year is taken", async () => {
  const modal = createModal();
  const year = Array.from({ length: 366 }, (_, days) => modal._addDays(DATE, days));

  assert.deepEqual(dates(await openWindow(taken(year))), ["", ""]);
});

test("does not continue with dates that are taken", () => {
  const refused = priced({ availability: { is_available: false } });
  const withSlots = (fields) => priced({ ...fields, boat: { price_ranges: [range({ timeslots: [{ id: 1, start_time: "10:00:00", duration: 240 }] })] } });
  const check = ({ boat, form, quote }) => {
    const modal = createModal({ boat, form });
    modal._clearInlineErrors = () => {};
    modal.state.quote = quote;
    return [modal._validateStep(1), modal.shown];
  };
  const message = "These dates are not available. Please choose other dates.";

  assert.deepEqual(check({ quote: refused }), [false, message], "refused by the API");
  assert.deepEqual(check({ boat: taken([DATE]), quote: priced() }), [false, message], "taken in the calendar");
  assert.deepEqual(
    check({ boat: taken(["2099-06-11"]), form: { date_end: "2099-06-12" }, quote: priced() }),
    [false, message],
    "a taken day inside the range"
  );
  assert.deepEqual(check({ quote: priced() }), [true, undefined], "free day");
  assert.deepEqual(
    check({ quote: withSlots({ availability: { is_available: false } }), form: { timeslot_id: "1" } }),
    [true, undefined],
    "a free schedule on a day that is only partly taken"
  );
});

'use strict';

const API = '../../backend/api/index.php';
const state = { users: [], rides: [], userId: '', trip: null, time: 'morning', seats: 1, tripFilter: 'upcoming', noticeIds: [] };
const $ = (selector) => document.querySelector(selector);

async function request(action, { method = 'GET', body, query = {} } = {}) {
  const params = new URLSearchParams({ action, ...query });
  const response = await fetch(`${API}?${params}`, {
    method,
    headers: body ? { 'Content-Type': 'application/json' } : {},
    body: body ? JSON.stringify(body) : undefined
  });
  const data = await response.json();
  if (!response.ok) throw new Error(data.error || 'No se pudo completar la acción.');
  return data;
}

function safe(value) {
  return String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
}

function currentUser() {
  return state.users.find((user) => String(user.id) === state.userId);
}

function when(value) {
  return new Date(String(value).replace(' ', 'T'));
}

function time(value) {
  return new Intl.DateTimeFormat('es-CO', { hour: '2-digit', minute: '2-digit', hour12: true }).format(when(value));
}

function dateParts(value) {
  const date = when(value);
  return {
    day: new Intl.DateTimeFormat('es-CO', { day: '2-digit' }).format(date),
    month: new Intl.DateTimeFormat('es-CO', { month: 'short' }).format(date).replace('.', '').toUpperCase(),
    year: date.getFullYear()
  };
}

function money(value) {
  return `$${Number(value).toLocaleString('es-CO', { maximumFractionDigits: 0 })} COP`;
}

function toast(message) {
  const element = $('#toast');
  element.textContent = message;
  element.classList.remove('hidden');
  clearTimeout(toast.timer);
  toast.timer = setTimeout(() => element.classList.add('hidden'), 3200);
}

function showView(name) {
  if (name === 'publish' && currentUser()?.rol !== 'TRANSPORTISTA') {
    toast('Publicar viajes está disponible para el Transportista.');
    return;
  }
  document.querySelectorAll('.view').forEach((view) => view.classList.toggle('hidden', view.id !== `view-${name}`));
  document.querySelectorAll('.navigation [data-view]').forEach((button) => {
    button.classList.toggle('active', button.dataset.view === name);
  });
  if (name === 'trips') loadTrips();
}

function updateRoleUI() {
  const isDriver = currentUser()?.rol === 'TRANSPORTISTA';
  $('#publish-nav').classList.toggle('hidden', !isDriver);
  if (!isDriver && !$('#view-publish').classList.contains('hidden')) showView('search');
}

function renderRides() {
  const origin = $('#origin-filter').value.trim().toLocaleLowerCase('es-CO');
  const destination = $('#destination-filter').value.trim().toLocaleLowerCase('es-CO');
  const date = $('#date-filter').value;
  const maxPrice = Number($('#price-filter').value);
  let rides = state.rides.filter((ride) =>
    String(ride.origen).toLocaleLowerCase('es-CO').includes(origin)
    && String(ride.destino).toLocaleLowerCase('es-CO').includes(destination)
    && (!date || String(ride.fecha_hora_salida).startsWith(date))
    && Number(ride.aporte_cupo) <= maxPrice
    && Number(ride.cupos_disponibles) >= state.seats
  );
  rides = rides.filter((ride) => {
    const hour = when(ride.fecha_hora_salida).getHours();
    return state.time === 'morning' ? hour < 12
      : state.time === 'afternoon' ? hour >= 12 && hour < 18
        : hour >= 18;
  });
  if ($('#sort').value === 'price') rides.sort((a, b) => Number(a.aporte_cupo) - Number(b.aporte_cupo));
  else rides.sort((a, b) => when(a.fecha_hora_salida) - when(b.fecha_hora_salida));

  $('#ride-count').textContent = `${rides.length} ${rides.length === 1 ? 'viaje disponible' : 'viajes disponibles'}`;
  $('#ride-list').innerHTML = rides.length ? rides.map((ride) => {
    const date = dateParts(ride.fecha_hora_salida);
    return `
    <article class="ride">
      <div class="driver"><div class="avatar">${safe(String(ride.transportista).slice(0, 1))}</div><div><div class="driver-name">${safe(ride.transportista)}</div><div class="rating">● &nbsp;4.9 ★</div></div></div>
      <div><div class="ride-date">${safe(`${date.day} ${date.month} ${date.year}`)}</div><div class="time">${safe(time(ride.fecha_hora_salida))}</div><div class="route">${safe(ride.origen)} <b>→</b> ${safe(ride.destino)}</div></div>
      <div class="seats">♙ &nbsp;${safe(ride.cupos_disponibles)} cupos disponibles</div>
      <div class="price">${safe(money(ride.aporte_cupo))}<small> /cup</small><button class="primary" data-reserve="${safe(ride.id)}">Reservar</button></div>
    </article>`;
  }).join('') : '<div class="empty">No hay viajes para estos filtros.</div>';
}

function confirmRide(id) {
  if (currentUser()?.rol !== 'PASAJERO') {
    toast('Cambia al rol Pasajero para reservar.');
    return;
  }
  const ride = state.rides.find((item) => String(item.id) === String(id));
  if (!ride) return;
  state.trip = ride;
  $('#confirm-route').innerHTML = `${safe(ride.origen)}<br><strong>${safe(ride.destino)}</strong>`;
  $('#confirm-driver').textContent = ride.transportista;
  $('#confirm-price').textContent = money(ride.aporte_cupo);
  $('#confirm-total').textContent = money(ride.aporte_cupo);
  showView('confirm');
}

async function loadTrips() {
  const user = currentUser();
  if (!user) return;
  try {
    const trips = await request('trips', { query: { user_id: user.id, role: user.rol } });
    const visibleTrips = trips.filter((trip) => {
      const past = when(trip.fecha_hora_salida) < new Date();
      const completed = ['Cancelado', 'En curso', 'Finalizado'].includes(trip.estado);
      return state.tripFilter === 'history' ? past || completed : !past && !completed;
    });
    $('#my-trips').innerHTML = visibleTrips.length ? visibleTrips.map((trip) => {
      const date = dateParts(trip.fecha_hora_salida);
      const isDriver = user.rol === 'TRANSPORTISTA';
      const canManage = !['Cancelado', 'Finalizado', 'En curso'].includes(trip.estado);
      const canChange = isDriver && canManage;
      const canLeave = !isDriver && canManage;
      const badge = trip.estado === 'Cancelado' ? 'badge cancelled' : 'badge';
      const passengers = Number(trip.cupos_reservados);
      const count = isDriver ? `${passengers} ${passengers === 1 ? 'pasajero' : 'pasajeros'}` : '1 cupo reservado';
      return `<article class="trip">
        <div class="trip-date"><strong>${date.day}</strong><span>${date.month}</span><small>${date.year}</small></div>
        <div><span class="${badge}">${safe(trip.estado)}</span><h2 class="trip-route">${safe(trip.origen)} <span>→</span> ${safe(trip.destino)}</h2>
          <div class="trip-meta">${safe(time(trip.fecha_hora_salida))} &nbsp; · &nbsp; ${safe(trip.transportista)} &nbsp; · &nbsp; ${count}</div></div>
        ${canChange ? `<div class="trip-actions">
          <button class="warning" data-change="${safe(trip.id)}" data-time="${safe(trip.fecha_hora_salida)}" data-route="${safe(`${trip.origen} → ${trip.destino}`)}">Cambiar hora</button>
          <button class="cancel" data-cancel="${safe(trip.id)}">Cancelar viaje</button></div>` : ''}
        ${canLeave ? `<div class="trip-actions"><button class="leave" data-leave="${safe(trip.id)}">Salir del viaje</button></div>` : ''}
      </article>`;
    }).join('') : `<div class="empty">${state.tripFilter === 'history' ? 'No tienes viajes en tu historial.' : 'No tienes viajes próximos.'}</div>`;
  } catch (error) {
    $('#my-trips').innerHTML = `<div class="empty">${safe(error.message)}</div>`;
  }
}

async function loadNotifications() {
  if (!state.userId) return;
  try {
    const result = await request('notifications', { query: { user_id: state.userId } });
    const unread = Number(result.no_leidas);
    const currentIds = result.items.map((item) => String(item.id));
    const newNotice = currentIds.some((id) => !state.noticeIds.includes(id));
    state.noticeIds = currentIds;
    $('#notification-dot').classList.toggle('hidden', unread === 0);
    $('#notifications').innerHTML = result.items.length ? result.items.map((item) => `
      <div class="notice-item">${safe(item.mensaje)}<br><small>${safe(time(item.creada_en))}</small></div>`).join('') : '<div class="notice-item">Sin notificaciones nuevas.</div>';
    if (newNotice && currentUser()?.rol === 'PASAJERO') loadTrips();
  } catch (error) {
    console.error('Notificaciones:', error.message);
  }
}

async function selectUser(userId) {
  state.userId = String(userId);
  state.noticeIds = [];
  updateRoleUI();
  showView('search');
  await loadNotifications();
}

document.addEventListener('click', async (event) => {
  const bell = event.target.closest('#bell');
  if (bell) {
    $('#notification-panel').classList.toggle('hidden');
    try {
      await request('notification-read', { method: 'POST', body: { user_id: state.userId } });
    } catch (error) {
      console.error('Marcar notificaciones como leídas:', error.message);
    }
    await loadNotifications();
    return;
  }
  const nav = event.target.closest('[data-view]');
  if (nav) return showView(nav.dataset.view);
  const reserve = event.target.closest('[data-reserve]');
  if (reserve) return confirmRide(reserve.dataset.reserve);
  const change = event.target.closest('[data-change]');
  if (change) {
    $('#trip-id').value = change.dataset.change;
    $('#time-route').textContent = change.dataset.route;
    $('#new-time').value = String(change.dataset.time).replace(' ', 'T').slice(0, 16);
    $('#time-modal').classList.remove('hidden');
    return;
  }
  const cancel = event.target.closest('[data-cancel]');
  if (cancel) {
    if (!confirm('¿Cancelar este viaje? Se notificará a sus pasajeros.')) return;
    try {
      await request('cancel', { method: 'POST', body: { viaje_id: cancel.dataset.cancel, usuario_id: state.userId } });
      toast('Viaje cancelado; los pasajeros fueron notificados.');
      state.rides = await request('rides');
      renderRides();
      await loadTrips();
    } catch (error) { toast(error.message); }
    return;
  }
  const leave = event.target.closest('[data-leave]');
  if (leave) {
    if (!confirm('¿Quieres salir de este viaje? El cupo volverá a estar disponible.')) return;
    try {
      await request('cancel-reservation', {
        method: 'POST',
        body: { viaje_id: leave.dataset.leave, pasajero_id: state.userId }
      });
      toast('Saliste del viaje y el cupo quedó disponible.');
      state.rides = await request('rides');
      renderRides();
      await loadTrips();
    } catch (error) { toast(error.message); }
    return;
  }
  if (event.target.id === 'back-search') return showView('search');
  if (event.target.id === 'close-time') return $('#time-modal').classList.add('hidden');
  if (!event.target.closest('#notification-panel')) $('#notification-panel').classList.add('hidden');
});

document.querySelectorAll('[data-trip-filter]').forEach((button) => button.addEventListener('click', () => {
  state.tripFilter = button.dataset.tripFilter;
  document.querySelectorAll('[data-trip-filter]').forEach((tab) => tab.classList.toggle('active', tab === button));
  loadTrips();
}));

$('#active-user').addEventListener('change', (event) => selectUser(event.target.value));
$('#search-button').addEventListener('click', renderRides);
$('#origin-filter').addEventListener('input', renderRides);
$('#destination-filter').addEventListener('input', renderRides);
$('#date-filter').addEventListener('change', renderRides);
$('#sort').addEventListener('change', renderRides);
$('#price-filter').addEventListener('input', () => {
  $('#price-label').textContent = `$${Number($('#price-filter').value).toLocaleString('es-CO')} COP`;
  renderRides();
});
$('#clear-filters').addEventListener('click', () => {
  $('#origin-filter').value = '';
  $('#destination-filter').value = '';
  $('#date-filter').value = '';
  $('#price-filter').value = '15000';
  $('#price-label').textContent = '$15.000 COP';
  state.time = 'morning';
  state.seats = 1;
  document.querySelectorAll('#time-filters .chip').forEach((button, index) => button.classList.toggle('active', index === 0));
  document.querySelectorAll('#seat-filters .chip').forEach((button, index) => button.classList.toggle('active', index === 0));
  renderRides();
});
document.querySelectorAll('#time-filters .chip').forEach((button) => button.addEventListener('click', () => {
  state.time = button.dataset.time;
  document.querySelectorAll('#time-filters .chip').forEach((chip) => chip.classList.toggle('active', chip === button));
  renderRides();
}));
document.querySelectorAll('#seat-filters .chip').forEach((button) => button.addEventListener('click', () => {
  state.seats = Number(button.dataset.seats);
  document.querySelectorAll('#seat-filters .chip').forEach((chip) => chip.classList.toggle('active', chip === button));
  renderRides();
}));

$('#confirm-button').addEventListener('click', async () => {
  if (!state.trip) return;
  try {
    await request('reserve', { method: 'POST', body: { viaje_id: state.trip.id, pasajero_id: state.userId } });
    toast('Reserva confirmada. Quedaste suscrito a los cambios del viaje.');
    state.rides = await request('rides');
    state.tripFilter = 'upcoming';
    document.querySelectorAll('[data-trip-filter]').forEach((tab) => tab.classList.toggle('active', tab.dataset.tripFilter === 'upcoming'));
    showView('trips');
  } catch (error) { toast(error.message); }
});

$('#time-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  try {
    await request('change-time', {
      method: 'POST',
      body: { viaje_id: $('#trip-id').value, usuario_id: state.userId, fecha_hora_salida: $('#new-time').value }
    });
    $('#time-modal').classList.add('hidden');
    toast('Hora cambiada. Se notificó a los pasajeros.');
    state.rides = await request('rides');
    renderRides();
    await loadTrips();
  } catch (error) { toast(error.message); }
});

$('#publish-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const form = event.currentTarget;
  if (currentUser()?.rol !== 'TRANSPORTISTA') return toast('Selecciona el rol Transportista para publicar.');
  const fields = new FormData(form);
  try {
    await request('publish', { method: 'POST', body: {
      usuario_id: state.userId,
      origen: fields.get('origen'),
      destino: fields.get('destino'),
      fecha_hora_salida: `${fields.get('fecha')}T${fields.get('hora')}`,
      cupos: Number(fields.get('cupos')),
      aporte_cupo: Number(fields.get('aporte_cupo'))
    } });
    form.reset();
    toast('Viaje publicado.');
    showView('trips');
  } catch (error) { toast(error.message); }
});

async function start() {
  try {
    state.users = await request('users');
    $('#active-user').innerHTML = state.users.map((user) =>
      `<option value="${safe(user.id)}">${user.rol === 'TRANSPORTISTA' ? 'Transportista' : 'Pasajero'}: ${safe(user.nombre)}</option>`
    ).join('');
    state.userId = String(state.users.find((user) => user.rol === 'PASAJERO')?.id || state.users[0]?.id || '');
    $('#active-user').value = state.userId;
    updateRoleUI();
    const tomorrow = new Date();
    tomorrow.setDate(tomorrow.getDate() + 1);
    $('#publish-date').value = `${tomorrow.getFullYear()}-${String(tomorrow.getMonth() + 1).padStart(2, '0')}-${String(tomorrow.getDate()).padStart(2, '0')}`;
    state.rides = await request('rides');
    renderRides();
    await loadNotifications();
    setInterval(loadNotifications, 2500);
  } catch (error) {
    $('#ride-list').innerHTML = `<div class="empty">${safe(error.message)}</div>`;
  }
}

start();

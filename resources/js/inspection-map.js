import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const card = document.querySelector('[data-inspection-map-card]');
const canvas = card.querySelector('[data-inspection-map]');
const reset = card.querySelector('[data-inspection-map-reset]');
const message = card.querySelector('[data-inspection-map-message]');

async function showMap() {
    let map;
    message.textContent = 'Memuat batas wilayah Jawa Barat…';

    try {
        const response = await fetch(canvas.dataset.districtsUrl);
        if (!response.ok) throw new Error('Batas wilayah tidak tersedia.');
        const districts = await response.json();
        const areas = L.geoJSON(districts, {
            interactive: false,
            style: { color: '#779d96', weight: 1.15, fillColor: '#a6c8ad', fillOpacity: .62 },
        });
        const bounds = areas.getBounds();
        if (!bounds.isValid()) throw new Error('Batas wilayah tidak tersedia.');

        const point = canvas.hasAttribute('data-latitude')
            ? L.latLng(Number(canvas.dataset.latitude), Number(canvas.dataset.longitude))
            : null;
        map = L.map(canvas, {
            attributionControl: false,
            zoomControl: false,
            scrollWheelZoom: false,
            minZoom: 6,
            maxZoom: 13,
            zoomAnimation: !window.matchMedia('(prefers-reduced-motion: reduce)').matches,
        });
        areas.addTo(map);
        L.control.zoom({ position: 'topright', zoomInTitle: 'Perbesar peta', zoomOutTitle: 'Perkecil peta' }).addTo(map);

        function center() {
            if (point) {
                map.setView(point, 9, { animate: false });
            } else {
                map.fitBounds(bounds, { padding: [12, 12], animate: false });
            }
        }
        center();

        if (point) {
            const isReference = canvas.dataset.pointSource === 'reference';
            const tooltip = document.createElement('span');
            tooltip.textContent = canvas.dataset.pointLabel;
            L.circleMarker(point, {
                radius: 8, color: '#fff', weight: 3,
                fillColor: isReference ? '#2b6f88' : '#ec9b00', fillOpacity: 1,
            }).bindTooltip(tooltip).addTo(map);
        }

        message.hidden = true;
        reset.hidden = false;
        reset.addEventListener('click', center);
    } catch {
        map?.remove();
        message.textContent = 'Peta wilayah belum dapat dimuat.';
    }
}

showMap();

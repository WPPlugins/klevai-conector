(function () {
	'use strict';

	var config = window.klevaiLanding || {};
	var medir = config.medir || '';

	if (!medir || !navigator.sendBeacon) {
		return;
	}

	function enviar(t, n) {
		try {
			navigator.sendBeacon(medir, JSON.stringify({
				t: t,
				ruta: window.location.pathname,
				n: n || ''
			}));
		} catch (e) {
			// No storage, no cookies; ignore tracking failures silently.
		}
	}

	enviar('visita', '');

	document.addEventListener('click', function (event) {
		var objetivo = event.target;

		while (objetivo && objetivo !== document) {
			if (objetivo.getAttribute && objetivo.getAttribute('data-klevai-medir')) {
				enviar('clic', objetivo.getAttribute('data-klevai-medir'));
				return;
			}

			objetivo = objetivo.parentNode;
		}
	});
})();

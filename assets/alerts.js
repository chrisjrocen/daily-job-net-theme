// Job alerts signup: step 1 subscribes the address, step 2 saves categories and frequency.
document.querySelectorAll('.djn-signup').forEach(function (box) {
	var form = box.querySelector('.djn-signup__form');
	var prefs = box.querySelector('.djn-signup__prefs');
	var status = box.querySelector('.djn-signup__status');
	if (!form || !prefs) { return; }
	var email = '', token = '';

	function post(url, data) {
		return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
			.then(function (r) { return r.json(); });
	}
	function busy(f, on) { f.querySelector('button').disabled = on; }

	form.addEventListener('submit', function (e) {
		e.preventDefault();
		var data = Object.fromEntries(new FormData(form));
		delete data.redirect;
		busy(form, true);
		post(form.action, data).then(function (res) {
			status.textContent = res.message || '';
			busy(form, false);
			if (res.ok && res.token) {
				email = data.email; token = res.token;
				form.hidden = true; prefs.hidden = false;
				prefs.querySelector('input').focus();
			}
		}).catch(function () { status.textContent = 'That did not work. Please try again.'; busy(form, false); });
	});

	prefs.addEventListener('submit', function (e) {
		e.preventDefault();
		var fd = new FormData(prefs);
		busy(prefs, true);
		post(form.dataset.prefs, { email: email, token: token, categories: fd.getAll('categories[]'), frequency: fd.get('frequency') })
			.then(function (res) { status.textContent = res.message || ''; busy(prefs, false); if (res.ok) { prefs.hidden = true; } })
			.catch(function () { status.textContent = 'Your choices could not be saved. Please try again.'; busy(prefs, false); });
	});
});

;(function (ssaFormEmbed, undefined) {

	var appointmentId = null;
	// checks if the iframe is on the page.
	var updateFormField = function (e) {
		appointmentId = e.data.id;
		// gets the specific iframe that emit the message event
		var container = e.source.frameElement.parentNode;
		var input = container.querySelector('.ssa_appointment_form_field_appointment_id')
		
		if(!appointmentId) appointmentId='';
		
		input.setAttribute("value", appointmentId);
		input.dispatchEvent(new Event('change', { bubbles: true } ));
		typeof(gf_apply_rules) === "function" && gf_apply_rules(input.dataset.formId, JSON.parse(input.dataset.fields))
	};

	ssaFormEmbed.listen = function(e) {
		if (typeof e.data == 'object' && e.data.hasOwnProperty('ssaType')) {
			if (e.data.ssaType === 'appointment') {
				updateFormField(e);
			}
		}
	}

}(window.ssaFormEmbed = window.ssaFormEmbed || {}));

window.addEventListener('message', ssaFormEmbed.listen, false);
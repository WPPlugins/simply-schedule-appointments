var el = wp.element.createElement,
	registerBlockType = wp.blocks.registerBlockType,
	ServerSideRender = wp.serverSideRender,
	TextControl = wp.components.TextControl,
	InspectorControls = wp.blockEditor.InspectorControls;
	Button = wp.components.Button,
	CheckboxControl = wp.components.CheckboxControl,
	toggleControl = wp.components.ToggleControl,
	__ = wp.i18n.__;

registerBlockType("ssa/upcoming-appointments", {
	title: "Upcoming Appointments",
	description:
		__('Displays Upcoming Appointments. You can select what to show in the appointment card.', 'simply-schedule-appointments'),
	icon: "calendar-alt",
	category: "widgets",

	edit: function (props) {
		var options = [
			{
				value: "No upcoming appointments",
				label:
					"Message to display if customer has no upcoming appointments",
			},
		];

		var toggleElements = props.attributes.memberInfo.map((toggle, index) => {
			if (toggle.value === 'Display Team Members') {
				return el(
					"div",
					{ className: "ssa-toggle-input-container" },
					el(CheckboxControl, {
						onChange: function (isChecked) {
							const updatedmembersInformation = props.attributes.memberInfo.map((item, idx) => {
								if (idx === index) {
									return { ...item, checked: isChecked ? true : false };
								}
								return item;
							});
		
							props.setAttributes({ memberInfo: updatedmembersInformation });
						},
						label: toggle.label,
						checked: toggle.checked,
					})
				);
			}
		
			if (props.attributes.memberInfo.find(item => item.value === 'Display Team Members').checked) {
				return null;
			}
		
			return el(
				"div",
				{ className: "ssa-toggle-input-container" },
				el(CheckboxControl, {
					onChange: function (isChecked) {
						const updatedmembersInformation = props.attributes.memberInfo.map((item, idx) => {
							if (idx === index) {
								return { ...item, checked: isChecked ? true : false };
							}
							return item;
						});
		
						props.setAttributes({ memberInfo: updatedmembersInformation });
					},
					label: toggle.label,
					checked: toggle.checked,
				})
			);
		});

		var toggledisplayOptions = props.attributes.appointmentDisplay
		.filter(toggle => toggle.label === 'Appointment Types')
		.map((toggle, index) => {
			return el(
				"div",
				{ className: "ssa-checkboxes-input-container" },
				el(CheckboxControl, {
					onChange: function (isChecked) {
						const updatedDisplayOptions = props.attributes.appointmentDisplay.map((item, idx) => {
							if (idx === index) {
								return { ...item, checked: isChecked ? true : false };
							}
							return item;
						});
			
						props.setAttributes({ appointmentDisplay: updatedDisplayOptions });
					},
					label: toggle.label,
					checked: toggle.checked,
				})
			);
		});
		var toggleDisplayOptionsTwo = props.attributes.resourceOptions
		.filter(toggle => toggle.label === 'Disable')
		.map((toggle, index) => {
			return el(
				"div",
				{ className: "ssa-checkboxes-input-container" },
				el(CheckboxControl, {
					onChange: function (isChecked) {
						const updatedoptionsDisplays = props.attributes.resourceOptions.map((item, idx) => {
							if (idx === index) {
								return { ...item, checked: isChecked ? true : false };
							}
							return item;
						});
			
						props.setAttributes({ resourceOptions: updatedoptionsDisplays });
					},
					label: toggle.label,
					checked: toggle.checked,
				})
			);
		});

		if(props.attributes.type){
			let type = props.attributes.type;
			props.setAttributes({ resourceTypes : [type] });
			props.setAttributes({ type : '' } );
		}

		var rssTypeOptions = 
			{
				All: 'All',
			};
		Object.keys(ssaResources.types).forEach(function (key) {
			rssTypeOptions[key] = ssaResources.types[key]
		});

		function onCheckChange(label, isChecked) {
			const currentTypes = props.attributes.resourceTypes;
		
			if (isChecked && !currentTypes.includes(label)) {
				const updatedTypes = label === 'All' ? ['All'] : [...currentTypes, label];
				props.setAttributes({ resourceTypes: updatedTypes });
			} else if (!isChecked && currentTypes.includes(label)) {
				let updatedTypes;
				if (label === 'All') {
					updatedTypes = [];
				} else {
					updatedTypes = currentTypes.filter(type => type !== label);
					if (currentTypes.includes('All')) {
						updatedTypes = updatedTypes.filter(type => type !== 'All');
					}
				}
				props.setAttributes({ resourceTypes: updatedTypes });
			}
		}

		var disableResourceOption = props.attributes.resourceOptions.some(option => option.checked);

		var apptTypeCheckboxes;

		if (!disableResourceOption) {
			apptTypeCheckboxes = Object.keys(rssTypeOptions).filter((option) => {
				if (props.attributes.resourceTypes.includes('All')) {
					return option === 'All'
				}
				return true
			}).map(function (key) {
				// Render the checkboxes elements inside a parent container
				// Only render the uncheck all button besides the All checkbox
				return el(
					"div",
					{ className: "ssa-toggle-input-container" },
					el(CheckboxControl, {
						onChange: onCheckChange.bind(null, rssTypeOptions[key]),
						label: rssTypeOptions[key],
						checked: props.attributes.resourceTypes.includes(rssTypeOptions[key])
					}),
					(key === 'All' && !props.attributes.resourceTypes.includes('All') && props.attributes.resourceTypes.length) ?
						el(Button, {
							isSecondary: true,
							className: "ssa-block-booking-uncheck-all",
							onClick: function () {
								props.setAttributes({
									resourceTypes: [],
								});
							}
						}, 'Uncheck All') :
						null,
				)
			});
		}

		let showTeamMemberBlock = null;
		if (true == staff.enabled){
			showTeamMemberBlock = el(
				PanelBody,
				{ 
					title: __('Display Team Member Information', 'simply-schedule-appointments'), 
					initialOpen: false,
				},
				el('div', { className: 'panel-content' }, toggleElements),
			);
		}

		let showResourcesBlock = null;
		if (ssaResources.enabled && Object.keys(ssaResources.types).length > 0){
			showResourcesBlock = el(
				PanelBody,
				{ 
					title: __('Display Resources', 'simply-schedule-appointments'),
					initialOpen: false,
				},
				el('div', { className: 'panel-content' }, toggleDisplayOptionsTwo, apptTypeCheckboxes),
            );
		}

		return [
			el(ServerSideRender, {
				block: "ssa/upcoming-appointments",
				attributes: props.attributes,
			},
			el("div", {
				className: "ssa-block-handler",
			})
			),
			el(
				InspectorControls,
				{},
				el(
                    PanelBody,
                    { title: __('Display Information', 'simply-schedule-appointments'), initialOpen: false },
                    el('div', null, toggledisplayOptions)
                ),
				showBlock && showResourcesBlock,
				showBlock && showTeamMemberBlock,
			),
		];
	},

	save: function () {
		return null;
	},
});

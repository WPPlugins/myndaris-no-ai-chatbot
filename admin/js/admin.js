/**
 * Myndaris Chatbot - admin.
 *
 * Visual builder and code editor kept in sync on the SAME JSON textarea
 * (single source of truth). Import/export happen in the browser.
 *
 * Vanilla JS (jQuery is only used for the WordPress color picker).
 */
( function () {
	'use strict';

	var CFG = window.myndarisChatbotAdmin || {};
	var I18N = CFG.i18n || {};

	function intCfg( value, fallback ) {
		var n = parseInt( value, 10 );
		return n > 0 ? n : fallback;
	}

	var MAX_STEPS = intCfg( CFG.maxSteps, 2000 );
	var MAX_OPTIONS = intCfg( CFG.maxOptions, 30 );
	var MAX_ID_LEN = intCfg( CFG.maxIdLen, 64 );
	var MAX_LABEL_LEN = intCfg( CFG.maxLabelLen, 200 );
	var MAX_MESSAGE_LEN = intCfg( CFG.maxMessageLen, 2000 );
	var MAX_URL_LEN = intCfg( CFG.maxUrlLen, 2000 );
	var MAX_JSON_BYTES = intCfg( CFG.maxJsonBytes, 2097152 );

	// Link URLs accepted by the server.
	var LINK_URL = new RegExp( CFG.linkPattern || '', 'i' );

	// In-memory flow model. "steps" has no prototype so any valid ID is safe as a key.
	var model = emptyModel();

	// Why the JSON textarea cannot be used as a flow ('' when it can). Meanwhile
	// the builder is locked: an edit there would overwrite the text.
	var jsonError = '';

	// Items of the JSON textarea that the model leaves out or shortens.
	var skipped = 0;

	// Unsaved changes (to warn before leaving the page).
	var dirty = false;

	// Big flows: the destination lists are only filled when they are used.
	var LAZY_TARGETS_FROM = 150;
	var lazyTargets = false;

	var $form = null;
	var $flowArea = null;
	var $builderList = null;
	var $builderStatus = null;
	var $addStep = null;
	var $jsonStatus = null;
	var $copyStatus = null;
	var activateTab = function () {};

	/* ----------------------------------------------------------------- */
	/* Utilities                                                         */
	/* ----------------------------------------------------------------- */

	function emptyModel() {
		return { version: 1, start: '', steps: Object.create( null ) };
	}

	function t( key, fallback ) {
		return ( typeof I18N[ key ] === 'string' && I18N[ key ] ) ? I18N[ key ] : fallback;
	}

	function bySel( sel, ctx ) {
		return ( ctx || document ).querySelector( sel );
	}

	function sanitizeId( raw ) {
		raw = String( raw == null ? '' : raw ).replace( /[^a-zA-Z0-9_-]/g, '' ).slice( 0, MAX_ID_LEN );
		return raw === '__proto__' ? '' : raw;
	}

	/**
	 * Shortens a text like the server does: an emoji counts as one character.
	 */
	function clip( text, max ) {
		return text.length > max ? Array.from( text ).slice( 0, max ).join( '' ) : text;
	}

	function setText( el, text ) {
		el.textContent = text == null ? '' : String( text );
	}

	/**
	 * Shows a message in a status element (type: 'ok', 'warning' or 'error').
	 */
	function setStatus( el, msg, type ) {
		if ( ! el ) {
			return;
		}
		setText( el, msg );
		[ 'ok', 'warning', 'error' ].forEach( function ( name ) {
			el.classList.toggle( 'mcb-status-' + name, name === type );
		} );
	}

	/**
	 * WordPress sanitization stores a "<" typed in a text as "&lt;" (and may
	 * escape what follows it). Show the readable text in the builder fields;
	 * the value is only used as a form field value, never as HTML.
	 */
	function decodeEntities( text ) {
		return String( text == null ? '' : text )
			.replace( /&lt;/g, '<' )
			.replace( /&gt;/g, '>' )
			.replace( /&quot;/g, '"' )
			.replace( /&#0?39;/g, '\'' )
			.replace( /&amp;/g, '&' );
	}

	function stepIds() {
		return Object.keys( model.steps );
	}

	function hasStep( id ) {
		return !! id && Object.prototype.hasOwnProperty.call( model.steps, id );
	}

	function markDirty() {
		dirty = true;
	}

	/* ----------------------------------------------------------------- */
	/* Model <-> JSON textarea                                           */
	/* ----------------------------------------------------------------- */

	/**
	 * Parses a JSON text. AI assistants often wrap it in a ``` code block.
	 */
	function parseJson( text ) {
		return JSON.parse( text.replace( /^\s*```\w*|```\s*$/g, '' ).trim() );
	}

	/**
	 * Indented JSON, unless that would push a big flow over the size limit.
	 */
	function toJson( data ) {
		var json = JSON.stringify( data, null, 4 );
		return new Blob( [ json ] ).size > MAX_JSON_BYTES ? JSON.stringify( data ) : json;
	}

	/**
	 * Builds the flow model from any data (trusting nothing) and counts what it
	 * leaves out or shortens. Returns null when the data is not a flow. The
	 * server applies the definitive validation when saving.
	 */
	function readFlow( data ) {
		if ( ! data || typeof data !== 'object' || ! data.steps || typeof data.steps !== 'object' ) {
			return null;
		}

		var out = emptyModel();
		var rawIds = Object.keys( data.steps );
		var count = 0;
		var lost = 0;

		function isObject( value ) {
			if ( value && typeof value === 'object' ) {
				return true;
			}
			lost++;
			return false;
		}

		function readText( value, max ) {
			if ( value == null ) {
				return '';
			}
			var text = typeof value === 'object' ? '' : String( value );
			var short = clip( text, max );
			if ( typeof value === 'object' || short !== text ) {
				lost++;
			}
			return short;
		}

		rawIds.forEach( function ( rawId ) {
			var id = sanitizeId( rawId );
			var src = data.steps[ rawId ];
			if ( ! isObject( src ) ) {
				return;
			}
			if ( ! id || hasOwn( out.steps, id ) || count >= MAX_STEPS ) {
				lost++;
				return;
			}

			var node = { message: readText( src.message, MAX_MESSAGE_LEN ), options: [] };

			if ( src.options && isObject( src.options ) ) {
				Object.keys( src.options ).forEach( function ( key ) {
					var opt = src.options[ key ];
					if ( ! isObject( opt ) ) {
						return;
					}
					if ( node.options.length >= MAX_OPTIONS ) {
						lost++;
						return;
					}
					node.options.push( {
						label: readText( opt.label, MAX_LABEL_LEN ),
						next: sanitizeId( opt.next )
					} );
				} );
			}

			if ( src.link && isObject( src.link ) && ( src.link.label || src.link.url ) ) {
				node.link = {
					label: readText( src.link.label, MAX_LABEL_LEN ),
					url: readText( src.link.url, Infinity )
				};
			}

			out.steps[ id ] = node;
			count++;
		} );

		if ( rawIds.length && ! count ) {
			return null;
		}

		out.start = sanitizeId( data.start );
		if ( ! hasOwn( out.steps, out.start ) ) {
			lost += data.start ? 1 : 0;
			out.start = Object.keys( out.steps )[ 0 ] || '';
		}
		return { model: out, skipped: lost };
	}

	function hasOwn( obj, key ) {
		return Object.prototype.hasOwnProperty.call( obj, key );
	}

	/**
	 * Writes the model to the JSON textarea (source of truth).
	 */
	function writeTextarea() {
		$flowArea.value = toJson( model );
		jsonError = '';
		skipped = 0;
		setStatus( $jsonStatus, '' );
		showBuilderStatus();
		markDirty();
	}

	/**
	 * Reads the JSON textarea into the model. Returns false when it is not a flow.
	 */
	function readTextarea() {
		var flow = null;
		jsonError = '';
		skipped = 0;
		try {
			flow = readFlow( parseJson( $flowArea.value ) );
			if ( ! flow ) {
				jsonError = t( 'notAFlow', 'The JSON does not contain any valid step.' );
			}
		} catch ( e ) {
			jsonError = t( 'invalidJson', 'The JSON is not valid.' ) + ' (' + e.message + ')';
		}
		if ( flow ) {
			model = flow.model;
			skipped = flow.skipped;
		}
		setStatus( $jsonStatus, jsonError || skippedText(), jsonError ? 'error' : 'warning' );
		return ! jsonError;
	}

	function skippedText() {
		return skipped ? t( 'skipped', 'Items left out or shortened: %d' ).replace( '%d', String( skipped ) ) : '';
	}

	function showBuilderStatus() {
		var count = stepIds().length;
		var msg = [
			count ? t( 'stepCount', 'Steps: %d' ).replace( '%d', String( count ) ) : '',
			skippedText()
		].filter( Boolean ).join( '. ' );

		// Only when it changes: screen readers announce it, and this runs on every edit.
		if ( $builderStatus && $builderStatus.textContent !== msg ) {
			setStatus( $builderStatus, msg, skipped ? 'warning' : '' );
		}
	}

	/* ----------------------------------------------------------------- */
	/* Visual builder                                                    */
	/* ----------------------------------------------------------------- */

	function isOptionComplete( opt ) {
		return /\S/.test( opt.label ) && hasStep( opt.next );
	}

	function isLinkUrl( url ) {
		url = url.trim();
		return url.length <= MAX_URL_LEN && LINK_URL.test( url );
	}

	/**
	 * Fills a destination select. In big flows only the selected option is
	 * created at first (the full list is built on first use) so the builder
	 * stays fast.
	 */
	function fillTargetSelect( select, selected, full ) {
		while ( select.firstChild ) {
			select.removeChild( select.firstChild );
		}
		var empty = document.createElement( 'option' );
		empty.value = '';
		setText( empty, t( 'noTarget', '(no destination)' ) );
		select.appendChild( empty );

		var ids = full ? stepIds() : ( hasStep( selected ) ? [ selected ] : [] );
		ids.forEach( function ( id ) {
			var o = document.createElement( 'option' );
			o.value = id;
			setText( o, id );
			if ( id === selected ) {
				o.selected = true;
			}
			select.appendChild( o );
		} );
		if ( ! hasStep( selected ) ) {
			empty.selected = true;
		}
	}

	/**
	 * Builds the row of an option. "ref" holds the ID of its step, which changes
	 * when the step is renamed.
	 */
	function buildOption( ref, opt ) {
		var wrap = document.createElement( 'div' );
		wrap.className = 'mcb-opt-row';

		function indexOfRow() {
			return Array.prototype.indexOf.call( wrap.parentNode.children, wrap );
		}

		function current() {
			return model.steps[ ref.id ].options[ indexOfRow() ];
		}

		function refreshState( option ) {
			wrap.classList.toggle( 'mcb-opt-incomplete', ! isOptionComplete( option ) );
		}

		function update( key, value ) {
			var option = current();
			option[ key ] = value;
			refreshState( option );
			writeTextarea();
		}

		var label = document.createElement( 'input' );
		label.type = 'text';
		label.className = 'mcb-opt-label';
		label.placeholder = t( 'optionText', 'Button text' );
		label.setAttribute( 'aria-label', t( 'optionText', 'Button text' ) );
		label.maxLength = MAX_LABEL_LEN;
		label.value = decodeEntities( opt.label );
		label.addEventListener( 'input', function () {
			update( 'label', clip( label.value, MAX_LABEL_LEN ) );
		} );

		var select = document.createElement( 'select' );
		select.className = 'mcb-opt-next';
		select.setAttribute( 'aria-label', t( 'optionTarget', 'Destination step' ) );
		var filled = ! lazyTargets;
		fillTargetSelect( select, opt.next, filled );
		function fillAll() {
			if ( ! filled ) {
				filled = true;
				fillTargetSelect( select, current().next, true );
			}
		}
		if ( ! filled ) {
			[ 'pointerdown', 'mousedown', 'touchstart', 'focus', 'keydown' ].forEach( function ( type ) {
				select.addEventListener( type, fillAll );
			} );
		}
		select.addEventListener( 'change', function () {
			update( 'next', select.value );
		} );

		var del = document.createElement( 'button' );
		del.type = 'button';
		del.className = 'button-link-delete mcb-opt-del';
		setText( del, '×' );
		del.setAttribute( 'aria-label', t( 'deleteOption', 'Delete option' ) );
		del.title = t( 'deleteOption', 'Delete option' );
		del.addEventListener( 'click', function () {
			var card = wrap.closest( '.mcb-step-card' );
			model.steps[ ref.id ].options.splice( indexOfRow(), 1 );
			wrap.parentNode.removeChild( wrap );
			writeTextarea();
			card.querySelector( '.mcb-add-opt' ).focus();
		} );

		wrap.appendChild( label );
		wrap.appendChild( select );
		wrap.appendChild( del );
		refreshState( opt );
		return wrap;
	}

	function buildStepCard( stepId ) {
		var step = model.steps[ stepId ];
		var ref = { id: stepId };
		var card = document.createElement( 'div' );
		card.className = 'mcb-step-card';
		card.setAttribute( 'data-step-id', stepId );
		if ( model.start === stepId ) {
			card.classList.add( 'mcb-step-is-start' );
		}

		// Header: ID + start step + delete.
		var head = document.createElement( 'div' );
		head.className = 'mcb-step-head';

		var idLabel = document.createElement( 'label' );
		idLabel.className = 'mcb-step-id-label';
		var idText = document.createElement( 'span' );
		setText( idText, t( 'stepId', 'Step ID' ) );
		var idInput = document.createElement( 'input' );
		idInput.type = 'text';
		idInput.className = 'mcb-step-id';
		idInput.value = stepId;
		idInput.maxLength = MAX_ID_LEN;
		idInput.spellcheck = false;
		idInput.addEventListener( 'change', function () {
			renameStep( ref, idInput, card );
		} );
		idLabel.appendChild( idText );
		idLabel.appendChild( idInput );

		var startWrap = document.createElement( 'label' );
		startWrap.className = 'mcb-step-start';
		var startRadio = document.createElement( 'input' );
		startRadio.type = 'radio';
		startRadio.name = 'myndaris_chatbot_builder_start';
		startRadio.checked = ( model.start === stepId );
		startRadio.addEventListener( 'change', function () {
			var previous = $builderList.querySelector( '.mcb-step-is-start' );
			if ( previous ) {
				previous.classList.remove( 'mcb-step-is-start' );
			}
			card.classList.add( 'mcb-step-is-start' );
			model.start = ref.id;
			writeTextarea();
		} );
		var startSpan = document.createElement( 'span' );
		setText( startSpan, ' ' + t( 'startStep', 'Start step' ) );
		startWrap.appendChild( startRadio );
		startWrap.appendChild( startSpan );

		var delStep = document.createElement( 'button' );
		delStep.type = 'button';
		delStep.className = 'button-link button-link-delete mcb-step-del';
		setText( delStep, t( 'deleteStep', 'Delete step' ) );
		delStep.addEventListener( 'click', function () {
			if ( window.confirm( t( 'confirmDelete', 'Delete this step?' ) ) ) {
				deleteStep( ref.id );
			}
		} );

		head.appendChild( idLabel );
		head.appendChild( startWrap );
		head.appendChild( delStep );
		card.appendChild( head );

		// Bot message.
		var msgLabel = document.createElement( 'label' );
		msgLabel.className = 'mcb-step-msg-label';
		setText( msgLabel, t( 'botMessage', 'Bot message' ) );
		var msg = document.createElement( 'textarea' );
		msg.className = 'mcb-step-msg';
		msg.rows = 2;
		msg.maxLength = MAX_MESSAGE_LEN;
		msg.value = decodeEntities( step.message );
		msg.addEventListener( 'input', function () {
			model.steps[ ref.id ].message = clip( msg.value, MAX_MESSAGE_LEN );
			writeTextarea();
		} );
		msgLabel.appendChild( msg );
		card.appendChild( msgLabel );

		// Options.
		var optsWrap = document.createElement( 'div' );
		optsWrap.className = 'mcb-opts-wrap';
		var optsTitle = document.createElement( 'div' );
		optsTitle.className = 'mcb-opts-title';
		setText( optsTitle, t( 'options', 'Options (buttons)' ) );
		optsWrap.appendChild( optsTitle );

		var optsList = document.createElement( 'div' );
		step.options.forEach( function ( opt ) {
			optsList.appendChild( buildOption( ref, opt ) );
		} );
		optsWrap.appendChild( optsList );

		var addOpt = document.createElement( 'button' );
		addOpt.type = 'button';
		addOpt.className = 'button mcb-add-opt';
		setText( addOpt, t( 'addOption', 'Add option' ) );
		addOpt.addEventListener( 'click', function () {
			var opt = { label: '', next: '' };
			if ( model.steps[ ref.id ].options.length >= MAX_OPTIONS ) {
				setStatus( $builderStatus, t( 'maxOptions', 'Maximum number of options reached.' ), 'error' );
				return;
			}
			model.steps[ ref.id ].options.push( opt );
			optsList.appendChild( buildOption( ref, opt ) ).querySelector( '.mcb-opt-label' ).focus();
			writeTextarea();
		} );
		optsWrap.appendChild( addOpt );
		card.appendChild( optsWrap );

		// Optional final link.
		var linkWrap = document.createElement( 'div' );
		linkWrap.className = 'mcb-link-wrap';
		var hasLink = !! step.link;

		var linkToggle = document.createElement( 'label' );
		linkToggle.className = 'mcb-link-toggle';
		var linkCb = document.createElement( 'input' );
		linkCb.type = 'checkbox';
		linkCb.checked = hasLink;
		var linkToggleSpan = document.createElement( 'span' );
		setText( linkToggleSpan, ' ' + t( 'finalLink', 'Final link (call to action)' ) );
		linkToggle.appendChild( linkCb );
		linkToggle.appendChild( linkToggleSpan );
		linkWrap.appendChild( linkToggle );

		var linkFields = document.createElement( 'div' );
		linkFields.className = 'mcb-link-fields';

		var linkLabel = document.createElement( 'input' );
		linkLabel.type = 'text';
		linkLabel.placeholder = t( 'linkText', 'Link text' );
		linkLabel.setAttribute( 'aria-label', t( 'linkText', 'Link text' ) );
		linkLabel.maxLength = MAX_LABEL_LEN;
		linkLabel.value = hasLink ? decodeEntities( step.link.label ) : '';
		linkLabel.addEventListener( 'input', updateLink );

		var linkUrl = document.createElement( 'input' );
		linkUrl.type = 'text';
		linkUrl.className = 'code';
		linkUrl.placeholder = t( 'linkUrlHint', 'https://, mailto:, tel: or /page/' );
		linkUrl.setAttribute( 'aria-label', t( 'linkUrl', 'Link URL' ) );
		linkUrl.maxLength = MAX_URL_LEN;
		linkUrl.spellcheck = false;
		linkUrl.value = hasLink ? step.link.url : '';
		linkUrl.addEventListener( 'input', updateLink );

		linkFields.appendChild( linkLabel );
		linkFields.appendChild( linkUrl );
		linkWrap.appendChild( linkFields );

		linkCb.addEventListener( 'change', updateLink );

		function updateLink() {
			if ( linkCb.checked ) {
				model.steps[ ref.id ].link = {
					label: clip( linkLabel.value, MAX_LABEL_LEN ),
					url: linkUrl.value
				};
			} else {
				delete model.steps[ ref.id ].link;
			}
			refreshLink();
			writeTextarea();
		}

		function refreshLink() {
			var validUrl = isLinkUrl( linkUrl.value );
			linkFields.hidden = ! linkCb.checked;
			linkFields.classList.toggle( 'mcb-opt-incomplete', ! validUrl || ! /\S/.test( linkLabel.value ) );
			linkUrl.setAttribute( 'aria-invalid', String( ! validUrl ) );
		}

		refreshLink();
		card.appendChild( linkWrap );
		return card;
	}

	/**
	 * Rebuilds the list of steps. It does nothing while the builder is hidden: it
	 * is always rendered when its tab is shown.
	 */
	function renderBuilder() {
		if ( ! $builderList || $builderList.closest( '[hidden]' ) ) {
			return;
		}
		while ( $builderList.firstChild ) {
			$builderList.removeChild( $builderList.firstChild );
		}
		if ( $addStep ) {
			$addStep.disabled = !! jsonError;
		}
		if ( jsonError ) {
			setStatus( $builderStatus, jsonError, 'error' );
			return;
		}

		var ids = stepIds();
		var fragment = document.createDocumentFragment();
		if ( ! ids.length ) {
			var empty = document.createElement( 'p' );
			empty.className = 'mcb-builder-empty';
			setText( empty, t( 'noSteps', 'There are no steps yet. Add the first one.' ) );
			fragment.appendChild( empty );
		}

		lazyTargets = ids.length > LAZY_TARGETS_FROM;
		ids.forEach( function ( id ) {
			fragment.appendChild( buildStepCard( id ) );
		} );
		$builderList.appendChild( fragment );
		showBuilderStatus();
	}

	/* ----------------------------------------------------------------- */
	/* Model operations                                                  */
	/* ----------------------------------------------------------------- */

	function uniqueStepId( base ) {
		base = sanitizeId( base ) || 'step';
		var id = base;
		var n = 1;
		while ( hasStep( id ) ) {
			id = ( base.slice( 0, MAX_ID_LEN - String( n ).length - 1 ) + '_' + n );
			n++;
		}
		return id;
	}

	function addStep() {
		if ( stepIds().length >= MAX_STEPS ) {
			setStatus( $builderStatus, t( 'maxSteps', 'Maximum number of steps reached.' ), 'error' );
			return;
		}
		var id = uniqueStepId( t( 'newStepId', 'step' ) );
		model.steps[ id ] = { message: '', options: [] };
		if ( ! hasStep( model.start ) ) {
			model.start = id;
		}
		writeTextarea();
		renderBuilder();

		// The new step is always the last one.
		var card = $builderList.lastElementChild;
		card.scrollIntoView( { block: 'center' } );
		card.querySelector( '.mcb-step-msg' ).focus();
	}

	function deleteStep( stepId ) {
		var top = window.pageYOffset;
		var index = stepIds().indexOf( stepId );
		var card;

		delete model.steps[ stepId ];
		// Clear the options that pointed to it.
		stepIds().forEach( function ( id ) {
			model.steps[ id ].options.forEach( function ( o ) {
				if ( o.next === stepId ) {
					o.next = '';
				}
			} );
		} );
		if ( model.start === stepId ) {
			var keys = stepIds();
			model.start = keys.length ? keys[ 0 ] : '';
		}
		writeTextarea();
		renderBuilder();

		// The next step is now where the deleted one was: the screen and the focus stay there.
		window.scrollTo( 0, top );
		card = $builderList.children[ index ] || $builderList.lastElementChild;
		( card.querySelector( '.mcb-step-del' ) || $addStep ).focus();
	}

	/**
	 * Renames a step and everything that points to it. The cards are updated in
	 * place: rebuilding them here, when the field loses the focus, would swallow
	 * the click or the key press that caused it.
	 */
	function renameStep( ref, input, card ) {
		var oldId = ref.id;
		// "Opening hours" and "Teléfono" become "Opening_hours" and "Telefono". What an ID cannot have is removed
		// before the spaces are converted: a name in Arabic or Russian would become just "_".
		var newId = sanitizeId( input.value.normalize( 'NFD' ).replace( /[^\w\s-]/g, '' ).trim().replace( /\s+/g, '_' ) );
		var taken = newId !== oldId && hasStep( newId );

		if ( ! /[a-z0-9]/i.test( newId ) || taken ) {
			newId = oldId;
		}
		input.value = newId;
		if ( taken ) {
			setStatus( $builderStatus, t( 'idExists', 'That ID is already used by another step.' ), 'error' );
		}
		if ( newId === oldId ) {
			return;
		}

		// Rebuilt to keep the order of the steps.
		var steps = Object.create( null );
		stepIds().forEach( function ( id ) {
			steps[ id === oldId ? newId : id ] = model.steps[ id ];
			model.steps[ id ].options.forEach( function ( o ) {
				if ( o.next === oldId ) {
					o.next = newId;
				}
			} );
		} );
		model.steps = steps;
		if ( model.start === oldId ) {
			model.start = newId;
		}

		ref.id = newId;
		card.setAttribute( 'data-step-id', newId );
		$builderList.querySelectorAll( '.mcb-opt-next option' ).forEach( function ( o ) {
			if ( o.value === oldId ) {
				o.value = newId;
				setText( o, newId );
			}
		} );
		writeTextarea();
	}

	/* ----------------------------------------------------------------- */
	/* Tabs                                                              */
	/* ----------------------------------------------------------------- */

	function setupTabs() {
		var links = document.querySelectorAll( '[data-mcb-tab]' );
		var panels = document.querySelectorAll( '[data-mcb-panel]' );
		var referer = $form ? $form.querySelector( 'input[name="_wp_http_referer"]' ) : null;

		activateTab = function ( tab ) {
			var found = false;
			panels.forEach( function ( p ) {
				var match = ( p.getAttribute( 'data-mcb-panel' ) === tab );
				p.hidden = ! match;
				found = found || match;
			} );
			if ( ! found ) {
				return;
			}
			links.forEach( function ( l ) {
				var match = ( l.getAttribute( 'data-mcb-tab' ) === tab );
				l.classList.toggle( 'nav-tab-active', match );
				if ( match ) {
					l.setAttribute( 'aria-current', 'page' );
					// Return to this tab after saving.
					if ( referer ) {
						try {
							var url = new window.URL( l.href, window.location.href );
							referer.value = url.pathname + url.search;
						} catch ( e ) {}
					}
				} else {
					l.removeAttribute( 'aria-current' );
				}
			} );

			// Entering the builder: re-read the JSON (source of truth).
			if ( tab === 'builder' && $flowArea ) {
				readTextarea();
				renderBuilder();
			}
		};

		links.forEach( function ( l ) {
			l.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				activateTab( l.getAttribute( 'data-mcb-tab' ) );
				if ( window.history && window.history.replaceState ) {
					window.history.replaceState( null, '', l.getAttribute( 'href' ) );
				}
			} );
		} );

		// Keep the referer in sync with the tab shown on load.
		var active = document.querySelector( '[data-mcb-tab].nav-tab-active' );
		if ( active && referer ) {
			try {
				var url = new window.URL( active.href, window.location.href );
				referer.value = url.pathname + url.search;
			} catch ( e ) {}
		}
	}

	/* ----------------------------------------------------------------- */
	/* Code: export / import / format / copy                             */
	/* ----------------------------------------------------------------- */

	function copyFallback( text ) {
		var ta = document.createElement( 'textarea' );
		ta.value = text;
		ta.setAttribute( 'readonly', '' );
		ta.style.position = 'fixed';
		ta.style.top = '-9999px';
		document.body.appendChild( ta );
		ta.select();
		var ok = false;
		try {
			ok = document.execCommand( 'copy' );
		} catch ( e ) {
			ok = false;
		}
		document.body.removeChild( ta );
		setStatus( $copyStatus, ok ? t( 'copied', 'Copied.' ) : t( 'copyFailed', 'Copy failed.' ), ok ? 'ok' : 'error' );
	}

	/**
	 * Puts the content of a file in the JSON textarea.
	 */
	function importFlow( text ) {
		try {
			var data = parseJson( text );
			if ( ! readFlow( data ) ) {
				// Some other JSON file: the current flow is kept.
				setStatus( $jsonStatus, t( 'notAFlow', 'The JSON does not contain any valid step.' ), 'error' );
				return;
			}
			text = toJson( data );
		} catch ( e ) {
			// Not valid JSON: the text is shown as it is so that it can be fixed.
		}
		$flowArea.value = text;
		markDirty();
		if ( readTextarea() ) {
			setStatus( $jsonStatus, t( 'imported', 'Imported.' ) + ( skipped ? ' ' + skippedText() : '' ), skipped ? 'warning' : 'ok' );
		}
	}

	function setupCodeActions() {
		var exportBtn = bySel( '[data-mcb-export]' );
		var formatBtn = bySel( '[data-mcb-format]' );
		var importFile = bySel( '[data-mcb-import-file]' );
		var copyDoc = bySel( '[data-mcb-copy-doc]' );

		if ( exportBtn && $flowArea ) {
			exportBtn.addEventListener( 'click', function () {
				var blob = new Blob( [ $flowArea.value ], { type: 'application/json' } );
				var url = URL.createObjectURL( blob );
				var a = document.createElement( 'a' );
				a.href = url;
				a.download = t( 'exportName', 'flow.json' );
				document.body.appendChild( a );
				a.click();
				document.body.removeChild( a );
				window.setTimeout( function () {
					URL.revokeObjectURL( url );
				}, 1000 );
			} );
		}

		// Only changes the line breaks and the indentation, never the content.
		if ( formatBtn && $flowArea ) {
			formatBtn.addEventListener( 'click', function () {
				try {
					$flowArea.value = toJson( parseJson( $flowArea.value ) );
					markDirty();
				} catch ( e ) {}
				readTextarea();
			} );
		}

		if ( importFile && $flowArea ) {
			importFile.addEventListener( 'change', function () {
				var file = importFile.files && importFile.files[ 0 ];
				if ( ! file ) {
					return;
				}
				if ( file.size > MAX_JSON_BYTES ) {
					setStatus( $jsonStatus, t( 'fileTooLarge', 'The file is too large.' ), 'error' );
					importFile.value = '';
					return;
				}
				var reader = new FileReader();
				reader.onload = function () {
					importFlow( String( reader.result || '' ) );
					importFile.value = '';
				};
				reader.readAsText( file );
			} );
		}

		if ( copyDoc ) {
			copyDoc.addEventListener( 'click', function () {
				var pre = bySel( '[data-mcb-doc]' );
				if ( ! pre ) {
					return;
				}
				var text = pre.textContent;
				if ( navigator.clipboard && navigator.clipboard.writeText && window.isSecureContext ) {
					navigator.clipboard.writeText( text ).then( function () {
						setStatus( $copyStatus, t( 'copied', 'Copied.' ), 'ok' );
					}, function () {
						copyFallback( text );
					} );
				} else {
					copyFallback( text );
				}
			} );
		}

		// Re-parse when the JSON is edited by hand (debounced).
		if ( $flowArea ) {
			var timer = null;
			$flowArea.addEventListener( 'input', function () {
				markDirty();
				window.clearTimeout( timer );
				timer = window.setTimeout( readTextarea, 250 );
			} );
		}
	}

	/* ----------------------------------------------------------------- */
	/* Form: color pickers, validation, submit                           */
	/* ----------------------------------------------------------------- */

	function setupColorPickers() {
		if ( window.jQuery && window.jQuery.fn && window.jQuery.fn.wpColorPicker ) {
			window.jQuery( '.mcb-color-field' ).wpColorPicker( {
				change: markDirty,
				clear: markDirty
			} );
		}
	}

	function setupForm() {
		if ( ! $form ) {
			return;
		}

		// Any change in the form counts as unsaved work.
		$form.addEventListener( 'input', markDirty );
		$form.addEventListener( 'change', markDirty );

		// Enter inside the builder must not submit the whole settings form.
		if ( $builderList ) {
			$builderList.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Enter' && e.target && e.target.tagName === 'INPUT' ) {
					e.preventDefault();
					if ( e.target.classList.contains( 'mcb-step-id' ) ) {
						e.target.dispatchEvent( new Event( 'change', { bubbles: true } ) );
					}
				}
			} );
		}

		// An invalid field in a hidden tab: show that tab so the browser can point to it.
		$form.addEventListener( 'invalid', function ( e ) {
			var panel = e.target && e.target.closest ? e.target.closest( '[data-mcb-panel]' ) : null;
			if ( panel && panel.hidden ) {
				activateTab( panel.getAttribute( 'data-mcb-panel' ) );
			}
		}, true );

		$form.addEventListener( 'submit', function ( e ) {
			if ( $flowArea && ! readTextarea() ) {
				if ( ! window.confirm( t( 'invalidOnSubmit', 'The flow JSON is not valid. Save the other settings anyway?' ) ) ) {
					e.preventDefault();
					activateTab( 'code' );
					$flowArea.focus();
					return;
				}
			}
			dirty = false;
		} );

		window.addEventListener( 'beforeunload', function ( e ) {
			if ( dirty ) {
				e.preventDefault();
				e.returnValue = '';
			}
		} );
	}

	/* ----------------------------------------------------------------- */
	/* Init                                                              */
	/* ----------------------------------------------------------------- */

	function init() {
		$form = bySel( '.mcb-form' );
		$flowArea = bySel( '[data-mcb-flow-json]' );
		$builderList = bySel( '[data-mcb-builder-list]' );
		$builderStatus = bySel( '[data-mcb-builder-status]' );
		$addStep = bySel( '[data-mcb-add-step]' );
		$jsonStatus = bySel( '[data-mcb-json-status]' );
		$copyStatus = bySel( '[data-mcb-copy-status]' );

		if ( ! $form ) {
			return;
		}

		setupTabs();
		setupColorPickers();
		setupCodeActions();
		setupForm();

		if ( $flowArea && $addStep ) {
			$addStep.addEventListener( 'click', addStep );
			readTextarea();
			renderBuilder();

			// With the Back button, the browser gives back the edited flow when the page is already working.
			window.addEventListener( 'pageshow', function () {
				if ( $flowArea.value !== $flowArea.defaultValue ) {
					readTextarea();
					renderBuilder();
				}
			} );
		}
		dirty = false;
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();

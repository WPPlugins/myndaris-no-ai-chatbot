/**
 * Myndaris Chatbot - frontend.
 *
 * Option-based chatbot engine. It runs entirely in the browser: no requests
 * to the server. Safe rendering: always textContent / createElement, never
 * innerHTML with flow data.
 */
( function () {
	'use strict';

	var DATA = window.myndarisChatbotData || {};
	var FLOW = ( DATA.flow && typeof DATA.flow === 'object' ) ? DATA.flow : { version: 1, start: '', steps: {} };
	var I18N = DATA.i18n || {};
	var STORAGE_KEY = 'myndarisChatbotOpen';

	// Milliseconds between the two clicks of a double click.
	var DOUBLE_CLICK = 500;

	var root, panel, launcher, body, controls, backBtn, restartBtn, headerClose;
	var iconOpen, iconClose;
	var welcomeText = '';

	// Conversation trail: IDs of the steps shown, in order.
	var trail = [];

	// When the panel was last opened or closed, or the conversation last moved to another step.
	var changedAt;

	// Whether that was "Back", which can be pressed several times in a row.
	var undone = false;

	// Width of the messages when they were last placed.
	var bodyWidth;

	/* ----------------------------------------------------------------- */
	/* Safe helpers                                                      */
	/* ----------------------------------------------------------------- */

	function el( tag, cls ) {
		var node = document.createElement( tag );
		if ( cls ) {
			node.className = cls;
		}
		return node;
	}

	/**
	 * Decodes the few HTML entities that WordPress sanitization can leave in
	 * plain texts (for example "<" is stored as "&lt;"). The result is only
	 * ever used as text (textContent), never parsed as HTML.
	 */
	function decodeEntities( text ) {
		return String( text == null ? '' : text )
			.replace( /&lt;/g, '<' )
			.replace( /&gt;/g, '>' )
			.replace( /&quot;/g, '"' )
			.replace( /&#0?39;/g, '\'' )
			.replace( /&amp;/g, '&' );
	}

	/**
	 * Appends text keeping its line breaks as <br> nodes (no innerHTML).
	 */
	function appendMultiline( parent, text ) {
		var lines = String( text ).split( /\r?\n/ );
		lines.forEach( function ( line, idx ) {
			parent.appendChild( document.createTextNode( line ) );
			if ( idx < lines.length - 1 ) {
				parent.appendChild( document.createElement( 'br' ) );
			}
		} );
	}

	function getStep( id ) {
		if ( id === null || id === undefined || id === '' || ! FLOW.steps || typeof FLOW.steps !== 'object' ) {
			return null;
		}
		if ( ! Object.prototype.hasOwnProperty.call( FLOW.steps, id ) ) {
			return null;
		}
		var step = FLOW.steps[ id ];
		return ( step && typeof step === 'object' ) ? step : null;
	}

	/**
	 * Only http(s), mailto, tel and relative links are used (the server
	 * already validated them; this is defense in depth).
	 */
	function safeHref( url ) {
		url = String( url == null ? '' : url ).replace( /^\s+|\s+$/g, '' );
		if ( /^(https?:|mailto:|tel:)/i.test( url ) || /^[\/#?]/.test( url ) ) {
			return url;
		}
		return '';
	}

	function isExternal( href ) {
		if ( ! /^(https?:)?\/\//i.test( href ) ) {
			return false;
		}
		try {
			return new window.URL( href, window.location.href ).host !== window.location.host;
		} catch ( e ) {
			return true;
		}
	}

	function storeState( value ) {
		try {
			window.sessionStorage.setItem( STORAGE_KEY, value );
		} catch ( e ) {}
	}

	/* ----------------------------------------------------------------- */
	/* Rendering                                                         */
	/* ----------------------------------------------------------------- */

	function clearBody() {
		while ( body.firstChild ) {
			body.removeChild( body.firstChild );
		}
	}

	/**
	 * Removes the answer buttons of previous steps: only the current step is
	 * interactive, the chosen answers stay as bubbles.
	 */
	function removeOptions() {
		var blocks = body.querySelectorAll( '.mcb-options' );
		for ( var i = 0; i < blocks.length; i++ ) {
			blocks[ i ].parentNode.removeChild( blocks[ i ] );
		}
	}

	function renderWelcome() {
		if ( welcomeText ) {
			var p = el( 'p', 'mcb-welcome' );
			p.textContent = welcomeText;
			body.appendChild( p );
		}
	}

	function renderBotBubble( message ) {
		message = decodeEntities( message );
		if ( ! message.replace( /\s+/g, '' ) ) {
			return;
		}
		var row = el( 'div', 'mcb-msg-row mcb-msg-bot' );
		var bubble = el( 'div', 'mcb-bubble mcb-bubble-bot' );
		appendMultiline( bubble, message );
		row.appendChild( bubble );
		body.appendChild( row );
	}

	function renderUserChoice( label ) {
		var row = el( 'div', 'mcb-msg-row mcb-msg-user' );
		var bubble = el( 'div', 'mcb-bubble mcb-bubble-user' );
		bubble.textContent = label;
		row.appendChild( bubble );
		body.appendChild( row );
	}

	function renderOptions( step ) {
		var options = Array.isArray( step.options ) ? step.options : [];
		var wrap = el( 'div', 'mcb-options' );

		options.forEach( function ( opt ) {
			if ( ! opt || typeof opt !== 'object' || ! getStep( opt.next ) ) {
				return;
			}
			var label = decodeEntities( opt.label );
			if ( ! label ) {
				return;
			}
			var btn = el( 'button', 'mcb-option-btn' );
			btn.type = 'button';
			btn.textContent = label;
			btn.addEventListener( 'click', function () {
				choose( opt.next, label );
			} );
			wrap.appendChild( btn );
		} );

		// Final link (call to action).
		var link = step.link;
		if ( link && typeof link === 'object' && link.label ) {
			var href = safeHref( link.url );
			if ( href ) {
				var a = el( 'a', 'mcb-link-btn' );
				a.href = href;
				a.textContent = decodeEntities( link.label );
				if ( isExternal( href ) ) {
					a.target = '_blank';
					a.rel = 'noopener nofollow';
					var hint = el( 'span', 'mcb-sr-only' );
					hint.textContent = ' ' + ( I18N.newTab || '(opens in a new tab)' );
					a.appendChild( hint );
				} else if ( ! /^(mailto:|tel:)/i.test( href ) ) {
					// Same tab: do not leave the panel over the destination. With a link
					// to this same page it is only in the way on small screens.
					a.addEventListener( 'click', function ( e ) {
						if ( ! e.ctrlKey && ! e.metaKey && ! e.shiftKey && ( href.charAt( 0 ) !== '#' || coversPage() ) ) {
							closePanel( false );
						}
					} );
				}
				wrap.appendChild( a );
			}
		}

		if ( wrap.childNodes.length ) {
			body.appendChild( wrap );
		}
	}

	/**
	 * Adds a step to the conversation (no focus handling).
	 */
	function showStep( stepId ) {
		var step = getStep( stepId );
		if ( ! step ) {
			// Invalid destination: fall back to the start step.
			stepId = FLOW.start;
			step = getStep( stepId );
			if ( ! step ) {
				return;
			}
		}
		trail.push( stepId );
		renderBotBubble( step.message );
		renderOptions( step );
	}

	function updateControls() {
		var canGoBack = trail.length > 1;
		if ( backBtn ) {
			backBtn.hidden = ! canGoBack;
		}
		if ( restartBtn ) {
			restartBtn.hidden = ! canGoBack;
		}
		if ( controls ) {
			controls.hidden = ! canGoBack;
		}
	}

	/**
	 * Shows the last message from its first line. The start of the conversation
	 * is shown from the top, with the welcome text.
	 */
	function scrollToLatest() {
		var rows = body.querySelectorAll( '.mcb-msg-row' );
		var last = rows[ rows.length - 1 ];
		bodyWidth = body.clientWidth;
		if ( last && trail.length > 1 ) {
			body.scrollTop += last.getBoundingClientRect().top - body.getBoundingClientRect().top - 14;
		} else {
			body.scrollTop = 0;
		}
	}

	/**
	 * Not the time of the click: a page that was busy has only shown the change now.
	 */
	function noteChange() {
		changedAt = window.performance.now();
		undone = false;
	}

	/**
	 * Whether a click is the second one of a double click: the first one has just
	 * changed what is under the pointer. A key press has no "detail".
	 */
	function isDoubleClick( e ) {
		return !! e.detail && e.timeStamp - changedAt < DOUBLE_CLICK;
	}

	function isOpen() {
		return ! panel.hidden;
	}

	/**
	 * On small screens the open panel covers the page and the launcher (the
	 * stylesheet hides the launcher then).
	 */
	function coversPage() {
		return window.getComputedStyle( launcher ).visibility === 'hidden';
	}

	function focusFirstOption() {
		if ( ! isOpen() ) {
			return;
		}
		var first = body.querySelector( '.mcb-option-btn, .mcb-link-btn' );
		// After a long message the answers are further down: the arrow keys scroll and Tab reaches them.
		if ( ! first || first.getBoundingClientRect().bottom > body.getBoundingClientRect().bottom ) {
			first = body;
		}
		first.focus( { preventScroll: true } );
	}

	function afterChange() {
		noteChange();
		updateControls();
		scrollToLatest();
		focusFirstOption();
	}

	/* ----------------------------------------------------------------- */
	/* Navigation                                                        */
	/* ----------------------------------------------------------------- */

	function choose( nextId, label ) {
		removeOptions();
		renderUserChoice( label );
		showStep( nextId );
		afterChange();
	}

	/**
	 * Undoes the last answer. The rest of the conversation is not touched: screen
	 * readers read aloud everything that is added to it.
	 */
	function goBack() {
		if ( trail.length <= 1 ) {
			return;
		}
		var answers = body.querySelectorAll( '.mcb-msg-user' );
		var last = answers[ answers.length - 1 ];
		while ( last.nextSibling ) {
			body.removeChild( last.nextSibling );
		}
		body.removeChild( last );
		trail.pop();
		renderOptions( getStep( trail[ trail.length - 1 ] ) );
		afterChange();
		undone = true;
	}

	function restart() {
		trail = [];
		clearBody();
		renderWelcome();
		showStep( FLOW.start );
		afterChange();
	}

	/* ----------------------------------------------------------------- */
	/* Open / close                                                      */
	/* ----------------------------------------------------------------- */

	function openPanel( moveFocus ) {
		panel.hidden = false;
		launcher.setAttribute( 'aria-expanded', 'true' );
		launcher.setAttribute( 'aria-label', I18N.close || 'Close chat' );
		root.classList.add( 'mcb-is-open' );
		if ( iconOpen ) {
			iconOpen.hidden = true;
		}
		if ( iconClose ) {
			iconClose.hidden = false;
		}
		storeState( '1' );

		// The conversation starts the first time the panel is opened.
		if ( ! trail.length ) {
			showStep( FLOW.start );
			updateControls();
		}
		scrollToLatest();
		if ( moveFocus ) {
			focusFirstOption();
		}
	}

	function closePanel( returnFocus ) {
		panel.hidden = true;
		launcher.setAttribute( 'aria-expanded', 'false' );
		launcher.setAttribute( 'aria-label', I18N.open || 'Open chat' );
		root.classList.remove( 'mcb-is-open' );
		if ( iconOpen ) {
			iconOpen.hidden = false;
		}
		if ( iconClose ) {
			iconClose.hidden = true;
		}
		storeState( '0' );
		if ( returnFocus ) {
			launcher.focus();
		}
	}

	function togglePanel() {
		if ( isOpen() ) {
			closePanel( true );
		} else {
			openPanel( true );
		}
	}

	function onKeydown( e ) {
		if ( ( e.key !== 'Escape' && e.key !== 'Esc' ) || ! isOpen() ) {
			return;
		}
		var active = document.activeElement;
		var inside = !! active && root.contains( active );
		// Do not interfere when the visitor is working with something else on the
		// page, unless the panel covers it.
		if ( inside || ! active || active === document.body || coversPage() ) {
			closePanel( inside );
		}
	}

	/* ----------------------------------------------------------------- */
	/* Corner shared with other bars and buttons                         */
	/* ----------------------------------------------------------------- */

	// Pinned boxes taller than this are panels or overlays, not bars or buttons.
	var PINNED_LIMIT = 160;
	var PINNED_GAP = 12;
	var PINNED_CONTROLS = 'a, button, iframe, [role="button"]';
	var PINNED_POINTS = [ 0.1, 0.5, 0.9 ];

	/**
	 * Looks for what the theme or another plugin has pinned at a point of the screen. Keeps in "found" the top
	 * edge of the highest bar or button, and whether something is open there (a cookie notice, a chat, a menu...).
	 */
	function findPinned( widget, x, y, found ) {
		var content = false;

		document.elementsFromPoint( x, y ).forEach( function ( element ) {
			var pinned = element;
			var control = element.closest( PINNED_CONTROLS );
			var part, style, box, passThrough, bar, loose;

			if ( widget.contains( element ) ) {
				return;
			}

			while ( pinned ) {
				style = window.getComputedStyle( pinned );
				passThrough = 'none' === style.pointerEvents;
				if ( 'fixed' === style.position || ( 'sticky' === style.position && 'auto' !== style.bottom ) ) {
					break;
				}
				part = passThrough ? part : pinned;
				pinned = pinned.parentElement;
			}

			// The widget floats over the content of the page: only what is pinned to the screen matters.
			if ( ! pinned ) {
				content = true;
				return;
			}

			box = pinned.getBoundingClientRect();
			bar = ! passThrough && box.width >= window.innerWidth / 2;

			// What is in a container that lets the clicks through, or sticks out of it, counts on its own.
			loose = part && ( passThrough || box.top > y );
			if ( loose ) {
				box = part.getBoundingClientRect();
			}

			if ( box.height > PINNED_LIMIT ) {
				found.open = found.open || ! content;
				return;
			}
			found.open = found.open || !! pinned.querySelector( '[aria-expanded="true"]' );

			// Not a bar across the screen: the button itself counts, not the empty space around it.
			if ( ! bar && control && pinned.contains( control ) ) {
				box = control.getBoundingClientRect();
			} else if ( ! bar && ! loose && 'rgba(0, 0, 0, 0)' === style.backgroundColor && pinned.querySelector( PINNED_CONTROLS ) ) {
				return;
			}

			found.top = Math.min( found.top, box.top );
		} );
	}

	/**
	 * Distance to the bottom of the screen that leaves the widget above the bar or the button already pinned in its
	 * corner (the search button of the theme, the bottom bar of a shop on phones, another chat button...).
	 * It is 0 when the saved place is free, and Infinity when there is no room.
	 */
	function freeDistance( widget, button, property, found ) {
		var raised = widget.style.getPropertyValue( property );
		var distance = 0;
		var box, bottom, saved, turn;

		// Place of the widget with that distance: it is back where it was before anything is painted.
		function measure( value ) {
			widget.style.setProperty( property, value );
			box = button.getBoundingClientRect();
			// The second part takes away the movement of an entrance animation.
			bottom = widget.getBoundingClientRect().bottom - ( parseFloat( window.getComputedStyle( widget ).transform.split( ',' )[ 5 ] ) || 0 );
			saved = saved || parseFloat( window.getComputedStyle( widget ).getPropertyValue( property ) ) || 0;
			widget.style.setProperty( property, raised );
		}

		for ( turn = 0; turn < 6; turn++ ) {
			// The distance is a CSS custom property: without the inline value it is the saved one.
			measure( distance ? distance + 'px' : '' );
			found.top = Infinity;

			if ( box.width ) {
				PINNED_POINTS.forEach( function ( across ) {
					PINNED_POINTS.forEach( function ( down ) {
						findPinned( widget, box.left + box.width * across, box.top + ( bottom - box.top ) * down, found );
					} );
				} );
			}
			if ( Infinity === found.top ) {
				break;
			}

			distance = ( distance || saved ) + Math.ceil( bottom - found.top ) + PINNED_GAP;
			if ( distance > window.innerHeight / 2 ) {
				return Infinity;
			}
		}

		return distance;
	}

	/**
	 * Keeps the corner under control: now, when the page has loaded and a little later, because other plugins
	 * can add their buttons after that. While the widget is open it stays where it is.
	 */
	function watchCorner( widget, button, property, isBusy ) {
		var width = window.innerWidth;
		var waiting = false;
		var timer;

		// "only" limits the movement to one direction: 'up' or 'down'.
		function settle( only ) {
			var raised = parseFloat( widget.style.getPropertyValue( property ) ) || 0;
			var found = {};
			var distance;

			if ( isBusy() || ! document.elementsFromPoint ) {
				return;
			}

			distance = freeDistance( widget, button, property, found );

			// What is open can hide, replace or push what is below: the button keeps its place until it is closed.
			if ( raised && ( found.open || Infinity === distance ) ) {
				waiting = true;
				return;
			}
			if ( ( 'down' === only && ! waiting && distance > raised ) || ( 'up' === only && distance < raised ) ) {
				return;
			}
			waiting = found.open;

			// With no room left it stays in the saved place.
			widget.style.setProperty( property, distance && Infinity !== distance ? distance + 'px' : '' );
		}

		function settleTwice() {
			settle();
			window.setTimeout( settle, 3000 );
		}

		if ( 'complete' === document.readyState ) {
			settleTwice();
		} else {
			settle();
			window.addEventListener( 'load', settleTwice );
		}

		// Only for the width: on phones the height changes while scrolling, with the address bar.
		window.addEventListener( 'resize', function () {
			if ( width !== window.innerWidth ) {
				width = window.innerWidth;
				window.requestAnimationFrame( function () {
					if ( ! isBusy() ) {
						widget.style.removeProperty( property );
						settle();
					}
				} );
			}
		} );

		// A click can close the bar that was below, for example a cookie notice. Only to go back down: a menu
		// that has just been opened above another button must not push this one.
		document.addEventListener( 'click', function () {
			window.clearTimeout( timer );
			window.setTimeout( settle, 1000, 'down' );
		}, true );

		// Some buttons only appear after scrolling, such as the one of the theme to go back to the top.
		document.addEventListener( 'scroll', function () {
			window.clearTimeout( timer );
			timer = window.setTimeout( settle, 500, 'up' );
		}, { passive: true, capture: true } );

		// A button with a delay appears now.
		widget.addEventListener( 'animationstart', function ( event ) {
			if ( widget === event.target ) {
				settle();
			}
		} );

		return settle;
	}

	/* ----------------------------------------------------------------- */
	/* Init                                                              */
	/* ----------------------------------------------------------------- */

	function init() {
		root = document.querySelector( '[data-mcb-root]' );
		if ( ! root || root.getAttribute( 'data-mcb-ready' ) ) {
			return;
		}

		panel = root.querySelector( '.mcb-panel' );
		launcher = root.querySelector( '[data-mcb-launcher]' );
		body = root.querySelector( '.mcb-body' );
		controls = root.querySelector( '.mcb-controls' );
		backBtn = root.querySelector( '[data-mcb-back]' );
		restartBtn = root.querySelector( '[data-mcb-restart]' );
		headerClose = root.querySelector( '[data-mcb-close]' );
		iconOpen = root.querySelector( '.mcb-launcher-open' );
		iconClose = root.querySelector( '.mcb-launcher-close' );

		if ( ! panel || ! launcher || ! body ) {
			return;
		}
		root.setAttribute( 'data-mcb-ready', '1' );

		// The welcome text comes from the server-rendered markup.
		var welcomeEl = body.querySelector( '.mcb-welcome' );
		if ( welcomeEl ) {
			welcomeText = welcomeEl.textContent || '';
		}

		// Something else appears in the place of what was pressed: the answers of the next step, "Back", or the
		// page that was behind the panel. The second click of a double click would press it, unseen.
		document.addEventListener( 'click', function ( e ) {
			if ( isDoubleClick( e ) && ! ( undone && backBtn && backBtn.contains( e.target ) ) ) {
				e.preventDefault();
				e.stopPropagation();
			}
		}, true );

		launcher.addEventListener( 'click', function () {
			togglePanel();
			noteChange();
		} );

		if ( headerClose ) {
			headerClose.addEventListener( 'click', function () {
				closePanel( true );
				noteChange();
			} );
		}
		if ( backBtn ) {
			backBtn.addEventListener( 'click', goBack );
		}
		if ( restartBtn ) {
			restartBtn.addEventListener( 'click', restart );
		}
		document.addEventListener( 'keydown', onKeydown );

		// On small screens, a finger over the chat must not scroll the page behind, unless the conversation scrolls.
		panel.addEventListener( 'touchmove', function ( e ) {
			var scrolls = body.contains( e.target ) && body.scrollHeight > body.clientHeight;
			// On a page enlarged with two fingers, one finger moves the view: the close button can be out of it.
			var enlarged = window.visualViewport && window.visualViewport.scale > 1.01;
			if ( e.cancelable && e.touches.length < 2 && ! scrolls && ! enlarged && coversPage() ) {
				e.preventDefault();
			}
		}, { passive: false } );

		// Turning the phone changes the height of every message.
		window.addEventListener( 'resize', function () {
			if ( isOpen() && bodyWidth !== body.clientWidth ) {
				scrollToLatest();
			}
		} );

		// At the top of the screen there is the header of the theme, not buttons: the saved offset is enough.
		if ( /mcb-pos-bottom/.test( root.className ) ) {
			watchCorner( root, launcher, '--mcb-offset-y', isOpen );
		}

		// Remember open/closed during the browsing session (not personal data).
		// When restored, the panel does not steal the focus.
		var wasOpen = '0';
		try {
			wasOpen = window.sessionStorage.getItem( STORAGE_KEY ) || '0';
		} catch ( e ) {}
		if ( wasOpen === '1' ) {
			openPanel( false );
			// On small screens it would cover the page that the visitor has just opened.
			if ( coversPage() ) {
				closePanel( false );
			}
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();

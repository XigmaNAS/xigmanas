/*
	webterminal.js

	Part of XigmaNAS® (https://www.xigmanas.com).
	Copyright © 2018-2026 XigmaNAS® <info@xigmanas.com>.
	All rights reserved.

	Redistribution and use in source and binary forms, with or without
	modification, are permitted provided that the following conditions are met:

	1. Redistributions of source code must retain the above copyright notice, this
	   list of conditions and the following disclaimer.

	2. Redistributions in binary form must reproduce the above copyright notice,
	   this list of conditions and the following disclaimer in the documentation
	   and/or other materials provided with the distribution.

	THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS" AND
	ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE IMPLIED
	WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
	DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT OWNER OR CONTRIBUTORS BE LIABLE FOR
	ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL DAMAGES
	(INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR SERVICES;
	LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER CAUSED AND
	ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY, OR TORT
	(INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE OF THIS
	SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.

	The views and conclusions contained in the software and documentation are those
	of the authors and should not be interpreted as representing official policies
	of XigmaNAS®, either expressed or implied.
 */

/*
	Terminal in a dock at the bottom of the page.
	webterminal.open() opens a shell of the server, webterminal.open({ jail: "name" }) one of a
	running jail. The page asks webterminal.php for a terminal and shows it in a frame.
	There is a tab for each terminal, the ones which are not shown go on running.
*/
(function($) {
	"use strict";
	var meta = document.querySelector("meta[name=webterminal]");
	if (!meta) {
		return;
	}
	var settings = JSON.parse(meta.content);
	var text = settings.text;
	var BAR = 37;
	var MINIMUM = 80;
//	colours in the order of COLOURS
	var COLOURS = ["foreground", "background", "cursor", "selectionBackground", "black", "red", "green", "yellow", "blue", "magenta", "cyan", "white", "brightBlack", "brightRed", "brightGreen", "brightYellow", "brightBlue", "brightMagenta", "brightCyan", "brightWhite"];
	var palettes = {
		nord: { label: "Nord", light: "2e3440 eceff4 2e3440 d8dee9 3b4252 bf616a 5e8c4a b58a2c 5e81ac 9b6f95 3f8f9d a0a8b8 4c566a bf616a 5e8c4a b58a2c 5e81ac 9b6f95 3f8f9d eceff4", dark: "d8dee9 2e3440 d8dee9 434c5e 3b4252 bf616a a3be8c ebcb8b 81a1c1 b48ead 88c0d0 e5e9f0 4c566a bf616a a3be8c ebcb8b 81a1c1 b48ead 8fbcbb eceff4" },
		one: { label: "One", light: "383a42 fafafa 526fff dbe4f5 383a42 e45649 50a14f c18401 4078f2 a626a4 0184bc a0a1a7 696c77 e45649 50a14f c18401 4078f2 a626a4 0184bc fafafa", dark: "abb2bf 282c34 528bff 3e4451 282c34 e06c75 98c379 e5c07b 61afef c678dd 56b6c2 abb2bf 5c6370 e06c75 98c379 e5c07b 61afef c678dd 56b6c2 ffffff" },
		dracula: { label: "Dracula", light: "1f1f1f fffbeb 1f1f1f cfcfde 1f1f1f cb3a2a 14710a 846e15 644ac9 a3144d 036a96 cfcfde 6c664b d74c3c 198d0d 9a8218 7a63d6 b9205d 0a7ea8 fffbeb", dark: "f8f8f2 282a36 f8f8f2 44475a 21222c ff5555 50fa7b f1fa8c bd93f9 ff79c6 8be9fd f8f8f2 6272a4 ff6e6e 69ff94 ffffa5 d6acff ff92df a4ffff ffffff" }
	};
//	images/svg, where the name is not the one of the file
	var images = { maximize: "expand", restore: "compress", auto: "monitor", light: "sun", dark: "moon" };
	var host = null, place = null, dock = null, bar = null, title = null, strip = null, body = null, maximizeButton = null, floatButton = null, panel = null;
	var request = 0, mode = "normal";
//	the terminals of this page, the one which is shown, and whether another one is being opened
	var tabs = [], active = null, pending = false, pageFonts = false;
//	the box to search in the terminal and the match it is on
	var finder = null, found = null;

	var remember = function(name, value) {
		try {
			if (value === undefined) {
				return localStorage.getItem(name);
			}
			localStorage.setItem(name, value);
		} catch (error) {
//			the browser does not allow it, the default is used
		}
		return null;
	};

//	settings of the terminal, kept in the browser and applied at once
	var DEFAULT_SIZE = 11;
	var SIZES = [10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24];
	var systemDark = window.matchMedia("(prefers-color-scheme: dark)");
//	fonts which come with the WebGUI in www/fonts, the first one is the default; "device" is the one of the browser
	var FONTS = {
		liberation: { label: "Liberation Mono", family: "XigmaNAS Mono", files: [["LiberationMono-Regular", "normal"], ["LiberationMono-Bold", "bold"]] },
		dejavu: { label: "DejaVu Sans Mono", family: "XigmaNAS DejaVu", files: [["DejaVuSansMono", "normal"], ["DejaVuSansMono-Bold", "bold"]] },
		device: { family: "", files: [] }
	};
	var preferences = {};
	var readPreferences = function() {
		var saved = null;
		try {
			saved = JSON.parse(remember("webterminal.settings"));
		} catch (error) {
			saved = null;
		}
		saved = saved || {};
		preferences = {
			size: SIZES.indexOf(saved.size) >= 0 ? saved.size : DEFAULT_SIZE,
			theme: ["auto", "light", "dark"].indexOf(saved.theme) >= 0 ? saved.theme : "light",
			palette: Object.prototype.hasOwnProperty.call(palettes, saved.palette) ? saved.palette : "nord",
			font: Object.prototype.hasOwnProperty.call(FONTS, saved.font) ? saved.font : "liberation",
			readonly: saved.readonly === true
		};
	};
	readPreferences();
	var prefer = function(name, value) {
		preferences[name] = value;
		remember("webterminal.settings", JSON.stringify(preferences));
		applyStyle();
	};
	var theme = function() {
		if (preferences.theme === "auto") {
			return systemDark.matches ? "dark" : "light";
		}
		return preferences.theme;
	};
	var colours = function() {
		var values = palettes[preferences.palette][theme()].split(" ");
		var result = {};
		COLOURS.forEach(function(name, index) { result[name] = "#" + values[index]; });
		result.cursorAccent = result.background;
		return result;
	};

	var drawing = function(name) { return '<span class="svgicon svgicon-' + (images[name] || name) + '" aria-hidden="true"></span>'; };
//	a button with two states changes its drawing and its title
	var showState = function(element, name) { element.html(drawing(name)).attr({ title: text[name], "aria-label": text[name] }); };
	var button = function(name, label, action) {
		return $('<button type="button">').attr({ title: label, "aria-label": label }).html(drawing(name)).on("click", action);
	};

	var normalHeight = function() {
		var height = Number(remember("webterminal.height"));
		return Math.max(MINIMUM, Math.min(height >= MINIMUM ? height : Math.round(window.innerHeight * 0.4), window.innerHeight - 60));
	};

//	The terminals of this tab of the browser: they go on when the page is left, the next page connects to them again.
	var kept = function() {
		var saved = null;
		try {
			saved = JSON.parse(sessionStorage.getItem("webterminal.open"));
		} catch (error) {
			saved = null;
		}
		saved = saved || {};
//		one terminal, as it was kept before there were tabs
		var list = saved.tabs || (saved.id ? [{ id: saved.id, jail: "", number: 1 }] : []);
		return { tabs: list, active: saved.active || 0, mode: saved.mode };
	};
	var keep = function() {
		var list = tabs.filter(function(tab) { return tab.id; });
		try {
			if (list.length === 0) {
				sessionStorage.removeItem("webterminal.open");
				return;
			}
			sessionStorage.setItem("webterminal.open", JSON.stringify({
				tabs: list.map(function(tab) { return { id: tab.id, jail: tab.jail, number: tab.number }; }),
				active: Math.max(0, list.indexOf(active)),
				mode: mode
			}));
		} catch (error) {
			return;
		}
	};

//	The shortcut opens and minimizes the terminal. It is kept in the browser, because keyboards differ.
	var DEFAULT_KEYS = { alt: true, shift: true, code: "KeyC", label: "C" };
	var keys = DEFAULT_KEYS;
	var readKeys = function() {
		try {
			keys = JSON.parse(remember("webterminal.shortcut")) || DEFAULT_KEYS;
		} catch (error) {
			keys = DEFAULT_KEYS;
		}
	};
	readKeys();
	var recording = false;
	var keysText = function() {
		if (!keys.code) {
			return text.noshortcut;
		}
		return [keys.ctrl && text.ctrl, keys.alt && "Alt", keys.shift && text.shift, keys.meta && "Meta", keys.label].filter(Boolean).join("+");
	};
	var showKeys = function() {
		var hint = text.shortcut;
		$(".webterminal-keys").text(recording ? text.press : keysText()).toggleClass("webterminal-recording", recording).attr({ title: hint, "aria-label": (recording ? text.press : keysText()) + ". " + hint });
	};
	var record = function(value) {
		recording = value;
		showKeys();
	};
	var recordKey = function(event) {
		event.preventDefault();
		event.stopPropagation();
		if (/^(Control|Alt|Shift|Meta|AltGraph|Dead|Unidentified)$/.test(event.key) && !/^(Key|Digit)/.test(event.code)) {
			return;
		}
		var modified = event.ctrlKey || event.altKey || event.metaKey;
		if (event.key === "Escape") {
			record(false);
			return;
		}
		if (!modified && (event.key === "Delete" || event.key === "Backspace")) {
			keys = {};
		} else if (modified || /^F[0-9]+$/.test(event.key)) {
			var label = /^Digit/.test(event.code) ? event.code.slice(5) : /^Key/.test(event.code) && !/^[a-z]$/i.test(event.key) ? event.code.slice(3) : event.key === " " ? event.code : event.key;
			keys = { ctrl: event.ctrlKey, alt: event.altKey, shift: event.shiftKey, meta: event.metaKey, code: event.code, label: label.length === 1 ? label.toUpperCase() : label };
		} else {
//			a simple letter is needed for typing
			return;
		}
		remember("webterminal.shortcut", JSON.stringify(keys));
		record(false);
	};
	var setHeight = function(height) {
		document.documentElement.style.setProperty("--webterminal-height", height + "px");
//		the settings go above the bar, or below it when there is no room
		dock.toggleClass("webterminal-tall", window.innerHeight - height < 380);
	};
//	a window of its own inside of the page: it is moved by its bar and resized at its corner
	var drag = null, dragged = false;
	var floating = function() { return remember("webterminal.floating") === "yes"; };
	var between = function(value, low, high) { return Math.max(low, Math.min(value, Math.max(low, high))); };
	var savedGeometry = function() {
		try {
			return JSON.parse(remember("webterminal.window")) || {};
		} catch (error) {
			return {};
		}
	};
//	what was asked for, made to fit the window of the browser as it is now
	var geometry = function() {
		var saved = savedGeometry();
		var width = between(saved.width || 760, 320, window.innerWidth - 8);
		var height = between(saved.height || 420, 180, window.innerHeight - 8);
		return {
			width: width,
			height: height,
			left: between(typeof saved.left === "number" ? saved.left : Math.round((window.innerWidth - width) / 2), 0, window.innerWidth - width),
			top: between(typeof saved.top === "number" ? saved.top : window.innerHeight - height - 24, 0, window.innerHeight - (mode === "minimized" ? BAR : height))
		};
	};
//	the size the window was given: only one which the user changed is remembered
	var applied = { width: 0, height: 0 };
	var keepGeometry = function(moved) {
		if (!dock || !floating() || document.fullscreenElement) {
			return;
		}
		var box = dock[0].getBoundingClientRect();
		var wide = box.width > 0 && Math.abs(box.width - applied.width) > 1;
		var high = mode !== "minimized" && box.height > 0 && Math.abs(box.height - applied.height) > 1;
		if (!wide && !high && moved !== true) {
			return;
		}
		var saved = savedGeometry();
		if (wide || !saved.width) {
			applied.width = saved.width = box.width;
		}
		if (high || !saved.height) {
			applied.height = saved.height = high ? box.height : geometry().height;
		}
		if (moved === true || typeof saved.left === "number") {
			saved.left = box.left;
			saved.top = box.top;
		}
		remember("webterminal.window", JSON.stringify(saved));
	};
//	the terminal stays where it is in the page, moving its frame would load it again
	var placeWindow = function() {
		if (!dock) {
			return;
		}
		var on = floating();
		dock.toggleClass("webterminal-floating", on);
		$(document.body).toggleClass("webterminal-open", !host && !on);
		showState(floatButton, on ? "dock" : "float");
		if (on) {
			if (!bar.parent().is(dock)) {
				dock.prepend(bar);
			}
			dock.append(panel);
//			the whole screen is given by the style sheet
			if (document.fullscreenElement) {
				dock.css({ left: "", top: "", width: "", height: "" });
				return;
			}
			var size = geometry();
			applied = { width: size.width, height: mode === "minimized" ? BAR : size.height };
			dock.css({ left: size.left, top: size.top, width: applied.width, height: applied.height });
		} else {
			if (place) {
				bar.append(panel);
				if (!bar.parent().is(place)) {
					bar.appendTo(place);
				}
			} else if (dock.children().first().is(bar)) {
				dock.children(".webterminal-grip").after(bar);
			}
			dock.css({ left: "", top: "", width: "", height: "" });
		}
	};
	var toggleFloating = function() {
		remember("webterminal.floating", floating() ? "no" : "yes");
		if (large) {
			enlarge();
		}
		showPanel(false);
		if (dock) {
			setMode("normal");
			focusTerminal();
		}
	};
	var updateHeight = function() {
		if (!host) {
			setHeight(mode === "minimized" ? BAR : mode === "maximized" ? window.innerHeight : normalHeight());
		}
		placeWindow();
	};
	var setMode = function(value) {
		mode = value;
		if (tabs.length > 0) {
			keep();
		}
		if (host) {
//			the page shows or hides the place of the terminal
			$(host).trigger("webterminal:mode", [mode]);
		}
		dock.toggleClass("webterminal-minimized", mode === "minimized");
		updateHeight();
		if (!place) {
			showState(maximizeButton, mode === "maximized" ? "restore" : "maximize");
		}
		if (mode === "minimized") {
			leaveFullscreen();
			showSearch(false);
			showPanel(false);
		} else {
			focusTerminal();
		}
	};
	var getTerm = function() { return active && active.frame && active.frame.contentWindow && active.frame.contentWindow.term; };
	var focusTerminal = function() {
		var term = getTerm();
		if (term) {
			term.focus();
		}
	};

	var showPanel = function(visible) {
		if (visible && !place && mode === "minimized") {
			setMode("normal");
		}
		panel.prop("hidden", !visible);
		bar.find(".webterminal-settings").attr("aria-expanded", String(visible));
	};
	var buildPanel = function() {
		var size = $('<select id="webterminal_size">').append(SIZES.map(function(value) { return $("<option>").val(value).text(value + " px"); })).on("change", function() { prefer("size", Number(this.value)); });
		var themes = $('<div class="webterminal-themes" role="group">').attr("aria-label", text.theme).append(["auto", "light", "dark"].map(function(name) {
			return button(name, text[name], function() { prefer("theme", name); }).attr("data-theme", name);
		}));
		var palette = $('<select id="webterminal_palette">').append(Object.keys(palettes).map(function(name) { return $("<option>").val(name).text(palettes[name].label); })).on("change", function() { prefer("palette", this.value); });
		var font = $('<select id="webterminal_font">').append(Object.keys(FONTS).map(function(name) { return $("<option>").val(name).text(FONTS[name].label || text.devicefont); })).on("change", function() { prefer("font", this.value); });
		var readonly = $('<input type="checkbox" id="webterminal_readonly">').on("change", function() { prefer("readonly", this.checked); });
		var shortcutButton = $('<button type="button" class="webterminal-keys">').on("click", function() { record(!recording); }).on("blur", function() { record(false); });
		return $('<div class="webterminal-panel" hidden="hidden">').append(
			$('<label for="webterminal_size">').text(text.size),
			$('<div class="webterminal-row">').append(size, button("reset", text.defaultsize, function() { prefer("size", DEFAULT_SIZE); })),
			$('<p class="webterminal-hint">').text(text.wheel),
			$('<label for="webterminal_font">').text(text.font),
			font,
			$('<span class="webterminal-label">').text(text.theme),
			themes,
			$('<label for="webterminal_palette">').text(text.colours),
			palette,
			$('<label class="webterminal-check">').attr("title", text.readonlyhint).append(readonly, document.createTextNode(text.readonly)),
			$('<span class="webterminal-label">').text(text.keys),
			shortcutButton,
			$('<p class="webterminal-hint">').text(text.change)
		);
	};

//	a page with a place for the terminal is enlarged itself, with its bar and whatever it shows
	var large = false;
	var enlarge = function() {
		if (place) {
			large = !large;
			showState(maximizeButton, large ? "restore" : "maximize");
			$(host).trigger("webterminal:enlarge", [large]);
		} else {
			setMode(mode === "normal" ? "maximized" : "normal");
		}
	};
//	the whole screen, without the browser
	var fullscreen = function() {
		if (document.fullscreenElement) {
			document.exitFullscreen();
		} else if (document.documentElement.requestFullscreen) {
			(place && !floating() ? host.parentElement : dock[0]).requestFullscreen().then(focusTerminal, function() { return; });
		}
	};
	var leaveFullscreen = function() {
		if (document.fullscreenElement) {
			document.exitFullscreen();
		}
	};
//	what is selected in the terminal, or everything it still has
	var output = function() { return window.webterminal.selection() || window.webterminal.content(); };
	var copy = function() {
//		the clipboard interface of the browser needs HTTPS
		var area = $("<textarea readonly='readonly'>").css({ position: "fixed", opacity: 0 }).val(output()).appendTo(bar);
		area.trigger("select");
		document.execCommand("copy");
		area.remove();
		focusTerminal();
	};
	var download = function() {
		var link = document.createElement("a");
		link.href = URL.createObjectURL(new Blob([output()], { type: "text/plain" }));
		link.download = "terminal.txt";
		link.click();
		setTimeout(function() { URL.revokeObjectURL(link.href); }, 1000);
	};
//	Searches in what the browser has of the terminal, without regard to upper and lower case. A wrapped line counts as one.
	var matches = function(term, wanted) {
		var buffer = term.buffer.active, result = [], line = "", first = 0;
		for (var i = 0; i < buffer.length; i++) {
			var row = buffer.getLine(i), next = buffer.getLine(i + 1);
			if (line === "") {
				first = i;
			}
			line += row.translateToString(!(next && next.isWrapped));
			if (!(next && next.isWrapped)) {
				var lower = line.toLowerCase();
				for (var at = lower.indexOf(wanted); at >= 0; at = lower.indexOf(wanted, at + wanted.length)) {
					result.push({ row: first + Math.floor(at / term.cols), column: at % term.cols });
				}
				line = "";
			}
		}
		return result;
	};
//	step -1 goes up to older lines, 1 goes down, 0 looks for the newest match
	var search = function(step) {
		var term = getTerm();
		if (!term || !finder) {
			return;
		}
		var wanted = finder.find("input").val().toLowerCase();
		var all = wanted ? matches(term, wanted) : [];
		var index = -1;
		if (all.length > 0) {
			index = all.length - 1;
			if (step !== 0 && found) {
				var same = all.findIndex(function(match) { return match.row === found.row && match.column === found.column; });
				if (same >= 0) {
					index = (same + step + all.length) % all.length;
				}
			}
		}
		found = index < 0 ? null : all[index];
//		the colour of a selection is too faint to find it, a match is marked in yellow
		term.options.theme = found ? $.extend(colours(), { selectionBackground: "#ffd54f", selectionInactiveBackground: "#ffd54f", selectionForeground: "#1f1f1f" }) : colours();
		finder.find(".webterminal-count").text(wanted ? (index + 1) + "/" + all.length : "");
		if (found) {
			term.select(found.column, found.row, wanted.length);
			term.scrollToLine(Math.max(0, found.row - Math.floor(term.rows / 2)));
		} else {
			term.clearSelection();
		}
	};
	var showSearch = function(visible) {
		if (!finder) {
			return;
		}
		var was = !finder.prop("hidden");
		finder.prop("hidden", !visible);
		bar.find(".webterminal-search").attr("aria-expanded", String(visible));
		found = null;
		var term = getTerm();
		if (visible) {
			showPanel(false);
			finder.find("input").trigger("focus").trigger("select");
			search(0);
		} else if (was && term) {
			term.clearSelection();
			term.options.theme = colours();
			term.scrollToBottom();
			term.focus();
		}
	};
	var buildSearch = function() {
		var input = $('<input type="text" spellcheck="false" autocomplete="off">').attr({ placeholder: text.search, "aria-label": text.search }).on("input", function() { search(0); }).on("keydown", function(event) {
			if (event.key === "Enter") {
				event.preventDefault();
				search(event.shiftKey ? 1 : -1);
			} else if (event.key === "Escape") {
				event.preventDefault();
				showSearch(false);
			}
		});
		return $('<div class="webterminal-find" hidden="hidden" role="search">').append(
			input,
			$('<span class="webterminal-count" aria-live="polite">'),
			button("up", text.previous, function() { search(-1); }),
			button("down", text.next, function() { search(1); }),
			button("close", text.close, function() { showSearch(false); })
		);
	};
	var nameOf = function(tab) { return tab.jail || text.terminal + " " + tab.number; };
//	the smallest number which no terminal of the server has
	var nextNumber = function() {
		var number = 1;
		while (tabs.some(function(tab) { return !tab.jail && tab.number === number; })) {
			number++;
		}
		return number;
	};
	var drawTabs = function() {
		if (!strip) {
			return;
		}
		strip.empty().append(tabs.map(function(tab) {
			var name = $('<button type="button" role="tab" class="webterminal-tab-name">').attr({ "aria-selected": String(tab === active), title: nameOf(tab) }).text(nameOf(tab)).on("click", function() {
				activate(tab);
				if (mode === "minimized") {
					setMode("normal");
				}
			});
			var end = button("close", text.close, function() {
				if (!tab.frame || window.confirm(text.confirm)) {
					closeTab(tab);
				}
			}).addClass("webterminal-tab-close");
			return $('<span class="webterminal-tab" role="presentation">').toggleClass("webterminal-active", tab === active).append(name, end);
		}));
		var shown = strip.children(".webterminal-active")[0];
		if (shown) {
			shown.scrollIntoView({ block: "nearest", inline: "nearest" });
		}
	};
//	the frames lie on each other, a hidden one keeps its size and therefore its rows and columns
	var activate = function(tab) {
		if (tab !== active) {
			showSearch(false);
		}
		active = tab;
		tabs.forEach(function(other) { other.pane.toggleClass("webterminal-inactive", other !== tab); });
		drawTabs();
		keep();
		focusTerminal();
	};
	var add = function(terminal, number) {
		var tab = { id: terminal.id, jail: terminal.jail || "", number: number || nextNumber(), frame: null, watcher: 0, ready: false, gone: false };
		tab.pane = $('<div class="webterminal-pane">').appendTo(body);
		tabs.push(tab);
		return tab;
	};
	var remove = function(tab) {
		var index = tabs.indexOf(tab);
		if (index < 0) {
			return;
		}
		tab.gone = true;
		clearInterval(tab.watcher);
		tab.pane.remove();
		tabs.splice(index, 1);
		if (active === tab) {
			active = null;
			if (tabs.length > 0) {
				activate(tabs[Math.min(index, tabs.length - 1)]);
				return;
			}
		}
		drawTabs();
		keep();
	};
//	closes one terminal, the last one takes the dock with it
	var closeTab = function(tab) {
		ask({ action: "close", id: tab.id });
		remove(tab);
		if (tabs.length === 0) {
			close();
		}
	};
	var buildBar = function() {
		var opened = -Infinity;
		if (!pageFonts) {
			pageFonts = true;
			declareFonts(window);
		}
		strip = $('<div class="webterminal-tabs" role="tablist">');
		title = $('<span class="webterminal-title">').attr({ role: "img", "aria-label": text.terminal, title: text.terminal }).html(drawing("terminal"));
		panel = buildPanel();
		maximizeButton = button("maximize", text.maximize, enlarge).addClass("webterminal-maximize");
		floatButton = button("float", text.float, toggleFloating).addClass("webterminal-float");
		bar = $('<div class="webterminal-bar">').append(
			title,
			strip,
			button("plus", text.newtab, function() {
				if (mode === "minimized") {
					setMode("normal");
				}
				if (!pending) {
					start("", request);
				}
			}).addClass("webterminal-new webterminal-tool"),
			$('<span class="webterminal-lock">').attr("title", text.readonly).html(drawing("lock")),
			$('<span class="webterminal-gap">'),
			button("search", text.search, function() {
				if (mode === "minimized") {
					setMode("normal");
				}
				showSearch(finder.prop("hidden"));
			}).addClass("webterminal-search webterminal-tool").attr("aria-expanded", "false"),
			$('<button type="button" class="webterminal-settings">').attr({ title: text.settings, "aria-label": text.settings, "aria-expanded": "false" }).html(drawing("letters")).on("click", function() { showPanel(panel.prop("hidden")); }),
			button("stop", text.stop, function() { window.webterminal.interrupt(); }).addClass("webterminal-tool"),
			button("copy", text.copy, copy).addClass("webterminal-tool"),
			button("download", text.download, download).addClass("webterminal-tool"),
			button("minimize", text.minimize, function() { setMode(mode === "minimized" ? "normal" : "minimized"); }).addClass("webterminal-minimize"),
			floatButton,
			maximizeButton,
			button("fullscreen", text.fullscreen, fullscreen).addClass("webterminal-tool webterminal-fullscreen"),
			button("close", text.close, function() {
				if (host && host.hidden && !floating()) {
					open();
				} else if (tabs.length === 0 || window.confirm(text.confirm)) {
					close();
				}
			})
		).on("click", function(event) {
//			the whole bar opens a minimized terminal, the second click of a double click does nothing more
			if (mode === "minimized" && !dragged && !$(event.target).closest("button").length) {
				opened = event.timeStamp;
				setMode("normal");
			}
		}).on("pointerdown", function(event) {
			dragged = false;
			if (!dock || !floating() || event.button !== 0 || $(event.target).closest("button, .webterminal-panel").length) {
				return;
			}
			var box = dock[0].getBoundingClientRect();
			drag = { x: event.clientX - box.left, y: event.clientY - box.top, fromX: event.clientX, fromY: event.clientY };
			this.setPointerCapture(event.originalEvent.pointerId);
			dock.addClass("webterminal-moving");
			event.preventDefault();
		}).on("pointermove", function(event) {
			if (!drag || (!dragged && Math.abs(event.clientX - drag.fromX) + Math.abs(event.clientY - drag.fromY) < 4)) {
				return;
			}
			dragged = true;
			dock.css({
				left: between(event.clientX - drag.x, 0, window.innerWidth - dock[0].offsetWidth),
				top: between(event.clientY - drag.y, 0, window.innerHeight - dock[0].offsetHeight)
			});
		}).on("pointerup pointercancel", function() {
			if (drag) {
				drag = null;
				dock.removeClass("webterminal-moving");
				if (dragged) {
					keepGeometry(true);
				}
			}
		}).on("dblclick", function(event) {
			if (!floating() && (event.target === this || $(event.target).closest(title).length > 0) && event.timeStamp - opened > 1000) {
				enlarge();
			}
		});
//		a narrow bar has no room for all buttons
		if (window.ResizeObserver) {
			new ResizeObserver(function(entries) {
				var width = entries[0].contentRect.width;
				bar.toggleClass("webterminal-narrow", width > 0 && width < 480);
			}).observe(bar[0]);
		}
	};
	var build = function(value) {
		if (!place) {
			buildBar();
		}
		body = $('<div class="webterminal-body">');
		finder = buildSearch();
//		drag the upper edge: down to the bar minimizes the terminal, up from there brings it back
		var before = "", from = 0;
		var grip = $('<div class="webterminal-grip">').on("pointerdown", function(event) {
			if (mode === "maximized") {
				return;
			}
			event.preventDefault();
			this.setPointerCapture(event.originalEvent.pointerId);
			before = remember("webterminal.height") || "";
			from = event.originalEvent.clientY;
			dock.addClass("webterminal-moving");
		}).on("pointermove", function(event) {
			if (!dock.hasClass("webterminal-moving") || Math.abs(event.originalEvent.clientY - from) < 3) {
				return;
			}
			from = -10;
			var height = Math.round(window.innerHeight - event.originalEvent.clientY);
			var wanted = height < (BAR + MINIMUM) / 2 ? "minimized" : "normal";
			if (wanted === "normal") {
				remember("webterminal.height", Math.max(MINIMUM, height));
			}
			if (wanted !== mode) {
				setMode(wanted);
			} else {
				updateHeight();
			}
		}).on("pointerup pointercancel", function() {
			if (dock.hasClass("webterminal-moving") && mode === "minimized") {
				if (from < 0) {
//					it comes back with the height it had
					remember("webterminal.height", before);
				} else {
//					only a click
					setMode("normal");
				}
			}
			dock.removeClass("webterminal-moving");
		});
		dock = $('<section class="webterminal">').attr("aria-label", text.terminal).append(grip, place ? [] : [bar], body, finder, place ? [] : [panel]).appendTo(host || document.body);
		dock.toggleClass("webterminal-embedded", !!host);
		if (window.ResizeObserver) {
			new ResizeObserver(function() { keepGeometry(); }).observe(dock[0]);
		}
		$(document.body).toggleClass("webterminal-open", !host);
		showKeys();
		setMode(value);
		applyStyle();
	};

	var ask = function(data) {
		return $.ajax({ url: "/webterminal.php", method: "POST", dataType: "json", data: $.extend({ authtoken: settings.token }, data) });
	};

//	the message takes the place of the terminals, or the one of the terminal of a tab
	var fail = function(message, tab) {
		(tab ? tab.pane : body).empty().append($('<p class="webterminal-error" role="alert">').text(message));
	};

//	removes the terminals from the page, the shells go on
	var leave = function() {
		request++;
		tabs.forEach(function(tab) {
			tab.gone = true;
			clearInterval(tab.watcher);
		});
		tabs = [];
		active = null;
		pending = false;
		drawTabs();
		if (dock) {
//			the bar of a page which has a place for it is used again
			if (place) {
				bar.append(panel).detach().appendTo(place);
			}
			dock.remove();
			dock = null;
			finder = null;
			$(document.body).removeClass("webterminal-open");
		}
	};
	var close = function() {
//		also those which are kept but not shown
		var ids = (tabs.length > 0 ? tabs : kept().tabs).map(function(tab) { return tab.id; });
		leave();
		keep();
		ids.forEach(function(id) { ask({ action: "close", id: id }); });
		leaveFullscreen();
		if (place && large) {
			enlarge();
		}
		if (host) {
			mode = "minimized";
			$(host).trigger("webterminal:mode", [mode]);
		}
	};

	var applyStyle = function() {
		if (!bar) {
			return;
		}
		var name = theme();
		var palette = colours();
//		the tabs have the letters of the terminal
		var family = FONTS[preferences.font].family;
		strip.css({ "font-family": family ? '"' + family + '", monospace' : "monospace", "font-size": Math.min(preferences.size, 14) });
		bar.add(dock).toggleClass("webterminal-dark", name === "dark").toggleClass("webterminal-readonly", preferences.readonly);
		if (host) {
			$(host).trigger("webterminal:style", [{ dark: name === "dark", size: preferences.size, colours: palette }]);
		}
		panel.find("#webterminal_size").val(preferences.size);
		panel.find("#webterminal_font").val(preferences.font);
		panel.find("#webterminal_palette").val(preferences.palette);
		panel.find("#webterminal_readonly").prop("checked", preferences.readonly);
		panel.find("[data-theme]").each(function() { $(this).attr("aria-pressed", String($(this).attr("data-theme") === preferences.theme)); });
		if (!dock) {
			return;
		}
		bar.css({ "--webterminal-bg": palette.background, "--webterminal-fg": palette.foreground });
		body.css({ background: palette.background, color: palette.foreground });
		tabs.forEach(function(tab) {
			var inner = tab.ready && tab.frame.contentWindow;
			if (!inner || !inner.term) {
				return;
			}
			inner.term.options.theme = palette;
			inner.term.options.fontSize = preferences.size;
//			a safeguard against slips, not a security barrier
			inner.term.options.disableStdin = preferences.readonly;
			inner.document.documentElement.style.colorScheme = name;
			inner.document.body.style.background = palette.background;
			inner.term.fit();
			useFont(inner);
		});
	};

//	the fonts come with the WebGUI, the letters are the same on every computer
	var declareFonts = function(inner) {
		var style = inner.document.createElement("style");
		style.textContent = Object.keys(FONTS).map(function(name) {
			return FONTS[name].files.map(function(file) {
				return '@font-face { font-family: "' + FONTS[name].family + '"; font-weight: ' + file[1] + '; src: url("/fonts/' + file[0] + '.woff2") format("woff2"); }';
			}).join(" ");
		}).join(" ");
		inner.document.head.appendChild(style);
	};
//	the terminal measures the letters when the font is set, it has to be there by then
	var useFont = function(inner) {
		var name = preferences.font, family = FONTS[name].family;
		var use = function() {
			if (preferences.font === name && tabs.some(function(tab) { return tab.frame && tab.frame.contentWindow === inner; })) {
				inner.term.options.fontFamily = family ? '"' + family + '", monospace' : "monospace";
				inner.term.fit();
			}
		};
		if (!family) {
			use();
			return;
		}
		Promise.all(["normal", "bold"].map(function(weight) { return inner.document.fonts.load(weight + ' 11px "' + family + '"'); })).then(use, use);
	};

//	a thin scrollbar which is only seen while the pointer moves or the terminal scrolls
	var quietScrollbar = function(inner) {
		var root = inner.document.documentElement;
		var timer = 0;
		var style = inner.document.createElement("style");
		style.textContent = ".xterm-viewport { scrollbar-width: thin; scrollbar-color: transparent transparent; transition: scrollbar-color 0.5s ease; } .scrolling .xterm-viewport { scrollbar-color: rgba(128, 128, 128, 0.6) transparent; }";
		inner.document.head.appendChild(style);
		["mousemove", "wheel", "scroll"].forEach(function(name) {
			inner.addEventListener(name, function() {
				root.classList.add("scrolling");
				clearTimeout(timer);
				timer = setTimeout(function() { root.classList.remove("scrolling"); }, 1200);
			}, { passive: true, capture: true });
		});
	};

//	Ctrl and the wheel change the size of the letters instead of the zoom of the page
	var changeSize = function(event) {
		if (!event.ctrlKey || !event.deltaY) {
			return;
		}
		event.preventDefault();
		event.stopPropagation();
		var size = preferences.size + (event.deltaY < 0 ? 1 : -1);
		if (SIZES.indexOf(size) >= 0) {
			prefer("size", size);
		}
	};

//	Ctrl+W deletes a word in a shell, but the browser closes the tab and does not tell the page. It can only ask before: while Ctrl is held down in the terminal.
	var control = false;
	var watchControl = function(inner) {
		inner.addEventListener("keydown", function(event) {
//			the page gets the keys to load it again, the terminal goes on then
			control = event.ctrlKey && !/^(KeyR|F5)$/.test(event.code);
		}, true);
		["keyup", "blur"].forEach(function(name) {
			inner.addEventListener(name, function(event) { control = name === "keyup" && event.ctrlKey; }, true);
		});
	};
	window.addEventListener("beforeunload", function(event) {
		if (control && active) {
			control = false;
			event.preventDefault();
		}
	});

	var show = function(tab, terminal) {
		var frame = document.createElement("iframe");
		tab.frame = frame;
		frame.title = nameOf(tab);
		frame.addEventListener("load", function() {
			var inner = frame.contentWindow;
			var tries = 0;
//			ttyd starts with its own dark colours, the frame is shown when it has those of the settings
			var reveal = function() {
				window.requestAnimationFrame(function() {
					window.requestAnimationFrame(function() { $(inner.frameElement).addClass("webterminal-ready"); });
				});
			};
			var ready = function() {
				if (tab.gone || frame.contentWindow !== inner) {
					return;
				}
				if (!inner.term) {
					if (tries++ < 50) {
						setTimeout(ready, 50);
					} else {
						pending = false;
						reveal();
					}
					return;
				}
				declareFonts(inner);
				inner.term.options.cursorBlink = true;
//				tmux asks which terminal this is. It takes an answer after 5 seconds, from a slow browser, as typed text: do not answer.
				[{ final: "c" }, { prefix: ">", final: "c" }, { prefix: ">", final: "q" }, { prefix: "?", intermediates: "$", final: "p" }].forEach(function(question) {
					inner.term.parser.registerCsiHandler(question, function() { return true; });
				});
				quietScrollbar(inner);
				tab.ready = true;
				pending = false;
				applyStyle();
				reveal();
				inner.addEventListener("keydown", shortcut, true);
				inner.addEventListener("keydown", function(event) {
					if (event.ctrlKey && event.shiftKey && !event.altKey && event.code === "KeyF") {
						event.preventDefault();
						event.stopPropagation();
						showSearch(true);
					}
				}, true);
				watchControl(inner);
				inner.addEventListener("pointerdown", function() { showPanel(false); }, true);
//				a file dropped here must not replace the terminal, the page may take it
				["dragenter", "dragover", "drop"].forEach(function(name) {
					inner.addEventListener(name, function(event) {
						if (Array.prototype.indexOf.call(event.dataTransfer.types, "Files") >= 0) {
							event.preventDefault();
							if (host) {
								$(host).trigger("webterminal:drag");
							}
						}
					}, true);
				});
				inner.addEventListener("wheel", changeSize, { passive: false, capture: true });
				if (tab === active) {
					focusTerminal();
				}
			};
			ready();
		});
		//		letters drawn as text of the page look like the rest of the WebGUI
		frame.src = terminal.url + "?rendererType=dom&arg=" + encodeURIComponent(terminal.argument);
		tab.pane.empty().append(frame);
//		the server of the terminal ends with the shell
		tab.watcher = setInterval(function() {
			fetch(terminal.url + "token", { cache: "no-store" }).then(function(answer) {
				if (!answer.ok && !tab.gone) {
					closeTab(tab);
				}
			}).catch(function() {});
		}, 3000);
	};

	var connect = function(tab, terminal) {
//		the web server may still avoid the socket for a moment when the terminal before has ended
		var tries = 0;
		var wait = function() {
			fetch(terminal.url + "token", { cache: "no-store" }).then(function(answer) { return answer.ok; }, function() { return false; }).then(function(ready) {
				if (tab.gone) {
					return;
				}
				if (ready) {
					show(tab, terminal);
				} else if (tries++ < 12) {
					setTimeout(wait, 300);
				} else {
					pending = false;
					ask({ action: "close", id: tab.id });
					tab.id = "";
					keep();
					fail(text.error, tab);
				}
			});
		};
		wait();
	};
	var start = function(jail, number) {
		pending = true;
		ask({ action: "open", jail: jail }).then(function(terminal) {
			if (number !== request) {
				ask({ action: "close", id: terminal.id });
				return;
			}
//			the server gives a terminal again which nobody shows
			var same = tabs.filter(function(tab) { return tab.id === terminal.id; })[0];
			if (same) {
				pending = false;
				activate(same);
				return;
			}
			var tab = add(terminal);
			activate(tab);
			connect(tab, terminal);
		}, function(answer) {
			if (number === request) {
				pending = false;
				var message = answer.responseJSON && answer.responseJSON.error === "many" ? text.many : text.error;
				if (tabs.length > 0) {
					window.alert(message);
				} else {
					fail(message);
				}
			}
		});
	};
//	back to the terminals of this tab after the page has been loaded again
	var resume = function(saved, gone) {
		var number = request;
		var restored = saved.tabs.map(function(entry) { return add(entry, entry.number); });
		activate(restored[saved.active] || restored[0]);
		restored.forEach(function(tab) {
			ask({ action: "resume", id: tab.id }).then(function(terminal) {
				if (!tab.gone) {
					connect(tab, terminal);
				}
			}, function(answer) {
				if (tab.gone) {
					return;
				}
				if (answer.status === 409) {
					remove(tab);
					if (tabs.length === 0) {
						gone(number);
					}
				} else {
					fail(text.error, tab);
				}
			});
		});
	};

	var open = function(options) {
		var jail = options && options.jail ? String(options.jail) : "";
		var find = function() { return tabs.filter(function(tab) { return tab.jail === jail; })[0]; };
		if (dock && (tabs.length > 0 || pending)) {
			setMode(mode === "minimized" ? "normal" : mode);
		} else {
			var saved = kept();
			leave();
			build("normal");
			if (saved.tabs.length === 0) {
				start(jail, request);
				return;
			}
			resume(saved, function(number) { start(jail, number); });
		}
//		another jail gets a tab of its own
		if (options) {
			if (find()) {
				activate(find());
			} else if (!pending) {
				start(jail, request);
			}
		}
	};

//	Writes a command in the terminal of the server, the user presses Enter. The server refuses it while a program runs in it.
	var write = function(command) {
		var tries = 0;
		var attempt = function() {
			if (tries++ < 20) {
//				the command is for the server, not for a jail
				if (active && active.jail) {
					var server = tabs.filter(function(tab) { return !tab.jail; })[0];
					if (server) {
						activate(server);
					} else if (!pending) {
						start("", request);
					}
				}
				if (!active || active.jail || !getTerm()) {
					setTimeout(attempt, 300);
					return;
				}
				ask({ action: "write", id: active.id, text: command }).then(focusTerminal, function() { setTimeout(attempt, 300); });
			}
		};
		open();
		attempt();
	};

//	Opens the terminal, minimizes it and brings it back at its normal height; the whole window is only for the maximize button
	var toggle = function() {
		if (dock && mode !== "minimized" && (!host || floating())) {
			setMode("minimized");
			window.focus();
		} else {
			open();
		}
	};

	var shortcut = function(event) {
		if (recording) {
			recordKey(event);
			return;
		}
		if (!keys.code || event.code !== keys.code || event.ctrlKey !== !!keys.ctrl || event.altKey !== !!keys.alt || event.shiftKey !== !!keys.shift || event.metaKey !== !!keys.meta) {
			return;
		}
		event.preventDefault();
		event.stopPropagation();
		toggle();
	};

	document.addEventListener("fullscreenchange", function() {
		var label = document.fullscreenElement ? text.leavefullscreen : text.fullscreen;
		$(".webterminal-fullscreen").attr({ title: label, "aria-label": label });
		if (floatButton) {
			placeWindow();
		}
	});
	window.addEventListener("keydown", shortcut, true);
//	changed in another tab of the browser
	window.addEventListener("storage", function(event) {
		if (event.key === "webterminal.shortcut") {
			readKeys();
			showKeys();
		} else if (event.key === "webterminal.settings") {
			readPreferences();
			applyStyle();
		}
	});
	systemDark.addEventListener("change", function() { applyStyle(); });
	$(document).on("pointerdown", function(event) {
		if (dock && !panel.prop("hidden") && $(event.target).closest(".webterminal-panel, .webterminal-settings").length === 0) {
			showPanel(false);
		}
	});
	window.addEventListener("resize", function() {
		if (dock) {
			updateHeight();
		}
	});
	window.webterminal = {
		open: open,
		write: write,
		close: close,
		minimize: function() {
			if (dock) {
				setMode("minimized");
			}
		},
		style: function() { applyStyle(); },
//		what is selected in the terminal
		selection: function() {
			var term = getTerm();
			return term ? term.getSelection() : "";
		},
//		everything the terminal still has
		content: function() {
			var term = getTerm();
			var lines = [];
			if (term) {
				var buffer = term.buffer.active;
				for (var i = 0; i < buffer.length; i++) {
					var row = buffer.getLine(i);
					if (row.isWrapped && lines.length > 0) {
						lines[lines.length - 1] += row.translateToString(true);
					} else {
						lines.push(row.translateToString(true));
					}
				}
			}
			return lines.join("\n").replace(/\s+$/, "\n");
		},
//		Ctrl+C
		interrupt: function() {
			var term = getTerm();
			if (term) {
				term.input("\x03", true);
				term.focus();
			}
		}
	};

	$(function() {
		host = document.querySelector("[data-webterminal]");
		place = host && document.getElementById(host.getAttribute("data-webterminal"));
		if (place) {
			buildBar();
			bar.append(panel).appendTo(place);
			showKeys();
		}
		var saved = kept();
		if (!host && saved.tabs.length > 0) {
			build(saved.mode === "minimized" ? "minimized" : "normal");
			resume(saved, leave);
		}
		showKeys();
	});
}(jQuery));

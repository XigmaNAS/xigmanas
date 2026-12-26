/*
	command.js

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
// Command page (exec.php): the interactive terminal, uploaded scripts and PHP commands.
$(function() {
	"use strict";
	var box = $("#command_box");
	var text = JSON.parse(box.attr("data-text"));
	var state = $("#command_state");
	var label = "";
//	what the terminal does, empty until it is known
	var place = "";
	var messageTimer = 0;

	var showPanel = function(name) {
		$(".command-panel, .command-console").each(function() { this.hidden = this.id !== name; });
		$(".command-side [data-panel]").each(function() { $(this).parent().toggleClass("active", $(this).attr("data-panel") === name); });
		$("#command_terminal_bar").prop("hidden", name !== "panel_terminal");
		label = name === "panel_terminal" ? place : $(".command-side [data-panel=" + name + "] span").text();
		state.text(label);
	};
//	a message takes the place of the name of the tool for a moment
	var showMessage = function(message) {
		clearTimeout(messageTimer);
		state.text(message);
		messageTimer = setTimeout(function() {
			messageTimer = 0;
			state.text(label);
		}, 10000);
	};

//	--- terminal ---
	$(".command-side [data-panel]").on("click", function() {
		if ($(this).attr("data-panel") === "panel_terminal") {
			window.webterminal.open();
		} else {
			showPanel($(this).attr("data-panel"));
		}
	});
	$("#panel_terminal").on("webterminal:mode", function(event, mode) {
		if (mode !== "minimized") {
			showPanel("panel_terminal");
		} else {
			place = "";
			if (!this.hidden) {
				showPanel("panel_closed");
			}
		}
	}).on("webterminal:title", function(event, value) {
		place = value;
		if (!this.hidden) {
			label = value;
			if (messageTimer === 0) {
				state.text(label);
			}
		}
	}).on("webterminal:enlarge", function(event, large) {
		box.toggleClass("command-large", large);
	}).on("webterminal:style", function(event, look) {
		box.toggleClass("command-dark", look.dark);
		box[0].style.setProperty("--cc-bg", look.colours.background);
		box[0].style.setProperty("--cc-fg", look.colours.foreground);
	});

//	--- upload scripts: drop them on the page or select them ---
	var send = function(file) {
		var data = new FormData();
		data.append("action", "upload");
		data.append("script", file);
		data.append("authtoken", $("#frmExecPlus input[name=authtoken]").val());
		return fetch("exec.php", { method: "POST", body: data, credentials: "same-origin" }).then(function(response) {
//			an expired session is answered with the login page
			if (response.redirected || !response.ok) {
				throw new Error("No answer");
			}
			return response.json();
		});
	};
	var upload = function(files) {
		files = Array.prototype.slice.call(files);
		var maximum = Number(box.attr("data-upload-max"));
		if (files.length === 0) {
			return;
		}
		if (maximum > 0 && files.some(function(file) { return file.size > maximum - 65536; })) {
			showMessage(text.toolarge);
			return;
		}
		var answers = [];
		files.reduce(function(before, file) {
			return before.then(function() { return send(file); }).then(function(answer) { answers.push(answer); });
		}, Promise.resolve()).then(function() {
			var scripts = answers.filter(function(answer) { return answer.command; });
			var rejected = answers.filter(function(answer) { return answer.rejected; });
			if (scripts.length > 0) {
//				the command to run them is only written, the user presses Enter
				window.webterminal.write(scripts.map(function(answer) { return answer.command; }).join(" && "));
			}
			if (rejected.length > 0) {
				showMessage(text.notscript + " [" + rejected.map(function(answer) { return answer.rejected; }).join(", ") + "]");
			} else {
				showMessage(text.uploaded + " [" + scripts.map(function(answer) { return answer.file; }).join(", ") + "]");
			}
		}).catch(function() { showMessage(text.error); });
	};
	$("#command_upload").on("click", function() { $("#command_file").trigger("click"); });
	$("#command_file").on("change", function() {
		upload(this.files);
		this.value = "";
	});
	var drop = $("#command_drop");
	var withFiles = function(event) {
		return Array.prototype.indexOf.call(event.originalEvent.dataTransfer.types, "Files") >= 0;
	};
//	The sheet covers the page while a file is dragged over it and takes the file, also above the terminal, which is a frame.
	box.on("dragenter", function(event) {
		if (withFiles(event)) {
			drop.prop("hidden", false);
		}
	});
	$("#panel_terminal").on("webterminal:drag", function() { drop.prop("hidden", false); });
	drop.on("dragleave", function(event) {
		if (!this.contains(event.originalEvent.relatedTarget)) {
			drop.prop("hidden", true);
		}
	}).on("drop", function(event) {
		drop.prop("hidden", true);
		upload(event.originalEvent.dataTransfer.files);
	});
//	a file dropped next to it must not replace the page
	$(window).on("dragover drop", function(event) {
		if (withFiles(event)) {
			event.preventDefault();
		}
	});
	try {
		box.toggleClass("command-wide", localStorage.getItem("command.sidebar") === "hidden");
	} catch (ignore) {
//		the browser does not allow it, the sidebar is shown
	}
	$("#command_sidebar").on("click", function() {
		box.toggleClass("command-wide");
		try {
			localStorage.setItem("command.sidebar", box.hasClass("command-wide") ? "hidden" : "shown");
		} catch (ignore) {
			return;
		}
	});

	showPanel(box.attr("data-panel"));
	window.webterminal.style();
	if (box.attr("data-panel") === "panel_terminal") {
		window.webterminal.open();
	}
});

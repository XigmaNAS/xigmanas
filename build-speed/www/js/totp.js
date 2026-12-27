/*
	totp.js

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

// Two-factor authentication page (system_totp.php).
// Enable (start of the set up), Randomize and Cancel ask the server in the background and
// replace only the content of the form, so the page is not loaded again. "Randomize" gets
// just the new QR code and key. Without fetch() the buttons send the form as usual.
$(function() {
	var form = $("#iform");

//	send an action of the page; the anti-CSRF token is sent, the password fields are not
	var send = function(action, headers) {
		var data = new FormData();
		data.append("submit", action);
		data.append("authtoken", form.find("input[name=authtoken]").val());
		return fetch(window.location.href, {
			method: "POST",
			body: data,
			credentials: "same-origin",
			headers: headers
		}).then(function(response) {
			if (!response.ok) {
				throw new Error("status " + response.status);
			}
			return response;
		});
	};

//	something went wrong: show the page again, with whatever the server has now
	var reload = function() {
		window.location.reload();
	};

//	the server answers with a redirect to the page; take the form out of it
	var replaceForm = function(action) {
		return function(event) {
			if (!window.fetch) {
				return;
			}
			event.preventDefault();
			$(this).prop("disabled", true);
			send(action, {}).then(function(response) {
				return response.text();
			}).then(function(html) {
				var content = new DOMParser().parseFromString(html, "text/html").getElementById("iform");
				if (content === null) {
					throw new Error("no form");
				}
				form.html(content.innerHTML);
			}).catch(reload);
		};
	};

	$(document).on("click", "#button_setup", replaceForm("setup"));
	$(document).on("click", "#button_cancel", replaceForm("cancel"));
	$(document).on("click", "#button_randomize", function(event) {
		if (!window.fetch) {
			return;
		}
		event.preventDefault();
		var button = $(this).prop("disabled", true);
		send("randomize", {"X-Requested-With": "fetch"}).then(function(response) {
			return response.json();
		}).then(function(result) {
			$("#totp_qr").html(result.qr);
			$("#totp_key").text(result.key);
			button.prop("disabled", false);
		}).catch(reload);
	});
});

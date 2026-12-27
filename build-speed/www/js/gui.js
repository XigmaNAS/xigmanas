/*
	gui.js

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
	either expressed or implied, of the FreeBSD Project.
*/

// backward compatibility
function showElementById(id, state) {
	switch (state) {
		case "show":
	    		jQuery('#'+id).show(); break;
		case "hide":
			jQuery('#'+id).hide(); break;
	}
}

// prevent enter key in the form
jQuery(document).keypress(function(e){
	if (e.which == 13) {
		if (e.target.type == "text" || e.target.type == "checkbox") {
			e.preventDefault();
			return;
		}
	}
});

// backward compatibility - navigation
var navi = null;
$(document).ready(function(){
	navi = new NAVI;
});
function mopen(id) {
	if (navi) navi.mopen(id);
}
function mclose() {
	if (navi) navi.mclose();
}
function mclosetime() {
	if (navi) navi.mclosetime();
}
function mcancelclosetime() {
	if (navi) navi.mcancelclosetime();
}

// navi constructor and methods
var NAVI = function(){
	this.timeout = 500;
    	this.closetimer = null;
	this.ddmenuitem = null;
	this.setup();
};
NAVI.prototype = {
	setup: function() {
		var self = this;
		jQuery(document).click(function() {
			self.mclose();
		});
		// other setup...
	},
	mopen: function(id) {
		var self = this;
		this.mcancelclosetime();
		if (this.ddmenuitem) this.ddmenuitem.css('visibility', 'hidden');
		this.ddmenuitem = jQuery('#'+id).css('visibility', 'visible');
		return self;
	},
	mclose: function() {
		var self = this;
		if (this.ddmenuitem) this.ddmenuitem.css('visibility', 'hidden');
		return self;
	},
	mclosetime: function() {
		var self = this;
		this.closetimer = setTimeout(function() {
			self.mclose();
		}, this.timeout);
		return self;
	},
	mcancelclosetime: function() {
		var self = this;
		if (this.closetimer) {
			clearTimeout(this.closetimer);
			this.closetimer = null;
		}
		return self;
	},
};

// gui constructor and methods
var GUI = function(){
	this.timer = null;
	this.setup();
};
GUI.prototype = {
	setup: function() {
		var self = this;
		// other setup...
	},
	recall: function(firstTime, nextTime, url, data, callback) {
		var self = this;
		var nextTick = new Date().getTime() + firstTime + nextTime;
		self.timer = setTimeout(function ajaxFunc() {
			jQuery.when(
				jQuery.ajax({
					type: 'GET',
					url: url,
					dataType: 'json',
					data: data,
				})
			).then(function(data, textStatus, jqXHR) {
				var timeToSleep;
				callback(data, textStatus, jqXHR);
				do { // calculate next tick
					timeToSleep = nextTick - new Date().getTime();
					nextTick += nextTime; 
				} while (timeToSleep < 200); // skip to next tick if system is too slow
				self.timer = setTimeout(ajaxFunc, timeToSleep);
			}, function(jqXHR, textStatus, errorThrown) {
				clearTimeout(self.timer);
			});
		}, firstTime);
		return self;
	},
	ajax: function(url, data, callback) {
		var self = this;
		jQuery.when(
			jQuery.ajax({
				type: 'GET',
				url: url,
				dataType: 'json',
				data: data,
			})
		).then(function(data, textStatus, jqXHR) {
			callback(data, textStatus, jqXHR);
		}, function(jqXHR, textStatus, errorThrown) {
		});
		return self;
	}
};

// a round "x" inside text and search fields which empties them, shown while the user types
jQuery(function($){
	var icon = '<svg viewBox="0 0 16 16" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M2.343 13.657A8 8 0 1 1 13.658 2.343 8 8 0 0 1 2.343 13.657ZM6.03 4.97a.751.751 0 0 0-1.042.018.751.751 0 0 0-.018 1.042L6.94 8 4.97 9.97a.749.749 0 0 0 .326 1.275.749.749 0 0 0 .734-.215L8 9.06l1.97 1.97a.749.749 0 0 0 1.275-.326.749.749 0 0 0-.215-.734L9.06 8l1.97-1.97a.749.749 0 0 0-.326-1.275.749.749 0 0 0-.734.215L8 6.94Z"/></svg>';
//	the translated text comes with the page
	var label = $('meta[name=clear-label]').attr('content') || 'Clear';
	var fields = $('input[type=text],input[type=search]').not('[readonly]').not('.loginpage-body [name=username]');
//	the button is positioned on top of the field, the layout of the page does not change
	function place(field) {
		var input = $(field), button = input.data('clearButton');
		if (!input.data('typed') || !field.value || field.disabled || field.readOnly || !input.is(':visible')) {
			button.hide();
			return;
		}
		button.show().css({
			left: field.offsetLeft + field.offsetWidth - button.outerWidth() - 2,
			top: field.offsetTop + (field.offsetHeight - button.outerHeight()) / 2
		});
	}
	function placeAll() {
		fields.each(function(){ place(this); });
	}
	fields.each(function(){
		var input = $(this);
		var button = $('<button type="button" class="clearfield" tabindex="-1" ></button>').attr({title: label, 'aria-label': label}).html(icon).hide();
		if (input.parent().css('position') === 'static') input.parent().css('position','relative');
		input.addClass('hasclearfield').data('clearButton',button).after(button);
		button.on('click',function(){
			input.val('').trigger('input').trigger('change').trigger('focus');
		});
	});
//	the button shows up once the user types in the field, not for the values which came with the page
	fields.on('input',function(){ $(this).data('typed',true); place(this); });
	fields.on('change',function(){ place(this); });
//	fields can be shown, hidden or filled by other scripts
	$(document).on('change click',function(){ setTimeout(placeAll,0); });
	$(window).on('load resize',placeAll);
	placeAll();
});

/*!
This file is part of Automatic Product Categories for WooCommerce. For copyright and licensing information, please see ../../../../license/license.txt
*/

jQuery(document).ready(function($) {
	const settings = window.berrypressApcAdminPage || {};

	// Dismissable top bar (e.g. upgrade / promo notices)
	const $topBars = $(".berrypress-top-bar");
	const dismissLabel = settings.dismissTopBarLabel || "Dismiss this notice";

	$topBars.append(
		$("<button>", {
			type: "button",
			class: "berrypress-top-bar-dismiss berrypress-btn-reset",
			"aria-label": dismissLabel
		}).append($("<i>", {
			class: "berrypress-icon-close",
			"aria-hidden": "true"
		}))
	);

	$topBars.on("click", ".berrypress-top-bar-dismiss", function() {
		const cookieName = $(this).closest(".berrypress-top-bar").hasClass("berrypress-top-bar-promo")
			? settings.topBarCookieBf
			: settings.topBarCookie;
		document.cookie = cookieName + "=1; Max-Age=86400; Path=/; SameSite=Lax" +
			(window.location.protocol === "https:" ? "; Secure" : "");
		$(".berrypress-settings-container").addClass("berrypress-top-bar-dismissed");
	});
});

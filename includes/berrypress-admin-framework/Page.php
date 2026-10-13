<?php
namespace BerryPress\Admin;

defined( 'ABSPATH' ) || exit;

abstract class Page {
	
	public static function maybeRegisterBerryPressAdminMenu() {
		if (empty($GLOBALS['_registered_pages']['toplevel_page_berrypress'])) {
			$bpLabel = __('BerryPress', 'automatic-product-categories-for-woocommerce');
			$docsLabel = __('Documentation', 'automatic-product-categories-for-woocommerce');
			
			add_menu_page(
			   $bpLabel,
				__('BerryPress', 'automatic-product-categories-for-woocommerce'),
				'read',
				'berrypress',
				'',
				'data:image/svg+xml;base64,PD94bWwgdmVyc2lvbj0iMS4wIiBlbmNvZGluZz0iVVRGLTgiPz4KPHN2ZyBpZD0iV2Fyc3R3YV8xIiBkYXRhLW5hbWU9IldhcnN0d2EgMSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIiB2aWV3Qm94PSIwIDAgNTguNjkgNTkuOTYiPgogIDxwYXRoIGQ9Ik0xOC43Myw1Mi40NnYtNy4zN2MwLTIuMzgtLjY3LTQuNzEtMS44NC02LjM3bC0yLjg2LTQuMDktMy4yNS00LjY0LDMuMjUtNC42NCwyLjg2LTQuMDljMS4xNy0xLjY3LDEuODQtMy45OSwxLjg0LTYuMzd2LTcuMzdjMC0yLjcyLjYzLTUuMjcsMS43Mi03LjVoLTUuMzljLTIuOSwwLTUuMjQsMi4zNS01LjI0LDUuMjR2Ny43NGMwLDEuOTQtLjYsMy44NC0xLjcxLDUuNDNMMCwyOS45OGw4LjEsMTEuNTZjMS4xMiwxLjU5LDEuNzEsMy40OSwxLjcxLDUuNDN2Ny43NGMwLDIuOSwyLjM1LDUuMjQsNS4yNCw1LjI0aDUuMzljLTEuMS0yLjIzLTEuNzItNC43OC0xLjcyLTcuNVoiIHN0eWxlPSJmaWxsOiAjRkZGRkZGOyIvPgogIDxwYXRoIGQ9Ik01MS4wOSwyOWMzLjE5LTMuMDgsNS4xNy03LjMyLDUuMTctMTEuOTlDNTYuMjUsNy42Myw0OC4zMSwwLDM4LjU0LDBoLTUuODVjLTMuMjQsMC01Ljg2LDMuMzYtNS44Niw3LjV2Ny4zN2MwLDQuMDYtMS4xNyw3Ljk4LTMuMywxMS4wMmwtMi44Niw0LjA5LDIuODYsNC4wOWMyLjEzLDMuMDQsMy4zLDYuOTYsMy4zLDExLjAydjcuMzdjMCw0LjE0LDIuNjIsNy41LDUuODYsNy41aDguMjhjOS43NywwLDE3LjcxLTcuNjMsMTcuNzEtMTcuMDEsMC01Ljc3LTMuMDEtMTAuODgtNy42LTEzLjk1WiIgc3R5bGU9ImZpbGw6ICNGRkZGRkY7Ii8+Cjwvc3ZnPg==',
				59
			);

			add_action('admin_menu', function() use ($docsLabel) {
				remove_submenu_page('berrypress', 'berrypress');
				
				add_submenu_page(
					'berrypress',
					$docsLabel,
					$docsLabel,
					'read',
					'https://berrypress.com/docs/',
					''
				);
			}, 999);
			
			add_action('admin_footer', function() {
				echo('<script>(function(l) {l && (l.target=\'_blank\');})(document.querySelector(\'#toplevel_page_berrypress > ul a[href^="https://berrypress.com/"]\'));</script>');
			});
		}
	}

	// Cookies remembering that the top bar was dismissed (separate ones for the Black Friday bar and the upgrade bar)
	const TOP_BAR_COOKIE = 'phplugins_apc_top_bar_dismissed';
	const TOP_BAR_COOKIE_BF = 'phplugins_apc_top_bar_dismissed_bf';

	public static function should_show_friday_notice() {
		$current_date = current_time('Y-m-d');
		$black_friday_start = '2026-11-19'; // Black Friday start date
		$black_friday_end = '2026-11-30';   // End date
		return $current_date >= $black_friday_start && $current_date <= $black_friday_end;
	}

	/**
	 * Check if we're in Black Friday promotional period and return appropriate notice
	 *
	 * @param string $product_url URL to the product page
	 * @param string $product_name Name of the product (optional)
	 * @return string HTML for the promotional notice or empty string
	 */
	public static function get_black_friday_notice( $product_url, $product_name = 'Pro' ) {
		if ( self::should_show_friday_notice() ) {
			return sprintf(
				'<div class="berrypress-top-bar berrypress-top-bar-promo"><h2><span class="berrypress-fw-bold">%s</span> %s <a target="_blank" class="berrypress-btn berrypress-btn-secondary" href="%s">%s<i class="berrypress-icon-filled berrypress-icon-keyboard_double_arrow_right"></i></a></h2></div>',
				esc_html__( 'Our Black Friday sale is live!', 'automatic-product-categories-for-woocommerce' ),
				sprintf(
				/* translators: %s is the product name */
					esc_html__( 'Get %s 25%% OFF — plus discounts on all BerryPress products! ', 'automatic-product-categories-for-woocommerce' ),
					esc_html( $product_name )
				),
				esc_url( $product_url ),
				esc_html__( 'Get 25% OFF Now', 'automatic-product-categories-for-woocommerce' )
			);
		}


		return '';
	}
	
	function render() {
		$this->header();
		if (!apply_filters('berrypress_admin_page_replace_body', false, $this)) {
			$this->body();
		}
		$this->footer();
	}
	
	abstract function getNav();
	abstract function getLogoUrl();
	abstract function getProductUrl();
	abstract function getHeaderText();
	abstract function getAboveHeaderHtml();
	
	function header() {

	$nav = $this->getNav();
	$logo          = $this->getLogoUrl();
	$product_url    = $this->getProductUrl();
	$header_text   = $this->getHeaderText();
	$display_above_header   = $this->getAboveHeaderHtml();
	$top_bar_cookie         = self::should_show_friday_notice() ? self::TOP_BAR_COOKIE_BF : self::TOP_BAR_COOKIE;
	$top_bar_dismissed      = isset( $_COOKIE[ $top_bar_cookie ] )
		&& '1' === sanitize_text_field( wp_unslash( $_COOKIE[ $top_bar_cookie ] ) );

	?>
    <div class="berrypress-settings-container<?php echo $top_bar_dismissed ? ' berrypress-top-bar-dismissed' : ''; ?>">
		<?php echo(wp_kses_post($display_above_header)); ?>

        <header class="berrypress-header">
            <button id="berrypress-toggle-menu-mobile" class="berrypress-btn berrypress-btn-icon" aria-label="Toggle Sidebar"><i class="berrypress-icon-menu" aria-hidden="true"></i></button>
            <a href="<?php echo esc_url( $product_url ); ?>" target="_blank" class="berrypress-header-left">
                <img src="<?php
                // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                echo esc_url($logo);
                ?>" alt="<?php esc_attr_e("Logo", "automatic-product-categories-for-woocommerce"); ?>">
                <span class="berrypress-logo"><?php echo esc_html( $header_text ); ?></span>
            </a>
        </header>

        <!--  Sidebar + Content -->
        <div class="berrypress-main">
            <!-- Sidebar -->
            <aside id="berrypress-sidebar" class="berrypress-sidebar">
                <div class="berrypress-sidebar-header">
                    <h2><?php esc_html_e( 'Menu', 'automatic-product-categories-for-woocommerce' ); ?></h2>
                    <button class="berrypress-toggle-sidebar berrypress-btn berrypress-btn-icon" aria-label="Toggle Sidebar"><i class="berrypress-icon-first_page" aria-hidden="true"></i></button>
                </div>

                <ul class="berrypress-menu">
                    <?php foreach ($nav as $navItem) { ?>
                        <li <?php if ($navItem['active'] ?? false) { ?> class="active"<?php } ?>>
                            <a href="<?php echo(esc_url($navItem['link'])); ?>"
	                            <?php if (!empty($navItem['link_id'])) : ?>  id="<?php echo esc_attr($navItem['link_id']); ?>" <?php endif; ?>>
                                <i class="<?php echo(esc_attr($navItem['icon'])); ?>"></i>
					            <?php echo(esc_html($navItem['title'])); ?>
                            </a></li>
		            <?php } ?>
                </ul>

                <ul class="berrypress-menu">
                    <li><h3><?php esc_html_e( 'External Links', 'automatic-product-categories-for-woocommerce' ); ?></h3></li>

                    <li><a href="https://berrypress.com/" target="_blank"><i class="berrypress-icon-home"></i>BerryPress Website</a></li>
                    <li><a href="https://wordpress.org/support/plugin/automatic-product-categories-for-woocommerce/reviews/" target="_blank"><i class="berrypress-icon-star"></i><?php esc_html_e( 'Leave a Review', 'automatic-product-categories-for-woocommerce' ); ?></a></li>
                    <li><a href="https://berrypress.com/docs/automatic-product-categories-for-woocommerce/" target="_blank"><i class="berrypress-icon-library_books"></i><?php esc_html_e( 'Documentation', 'automatic-product-categories-for-woocommerce' ); ?></a></li>
                    <li><a href="https://wordpress.org/support/plugin/automatic-product-categories-for-woocommerce/" target="_blank"><i class="berrypress-icon-help"></i><?php esc_html_e( 'Support', 'automatic-product-categories-for-woocommerce' ); ?></a></li>
                </ul>

                <div class="berrypress-upgrade-box">
                    <div>
                        <i class="berrypress-icon-filled berrypress-icon-lock"></i>
                        <h4><?php esc_html_e( 'Unlock More Features!', 'automatic-product-categories-for-woocommerce' ); ?></h4>
                        <ul><li><?php esc_html_e( 'Upgrade to Pro today and take full advantage of all premium features.', 'automatic-product-categories-for-woocommerce' ); ?></li></ul>
                        <a href="https://berrypress.com/product/woocommerce/automatic-product-categories/" target="_blank" class="berrypress-btn berrypress-btn-primary"><?php esc_html_e( 'Upgrade to Pro', 'automatic-product-categories-for-woocommerce' ); ?></a>
                    </div>
                </div>
            </aside>

            <!-- Main -->
            <main id="berrypress-content" class="berrypress-content">

                <?php // WordPress moves admin notices to just after the first h1/h2 inside a .wrap, so this is where they end up ?>
                <div class="wrap berrypress-page-notices">
                    <h2></h2>
                </div>

                <div class="berrypress-notice berrypress-error php-apc-unsaved-changes" style="display: none;">
                   <i class="berrypress-icon-warning"></i> <?php esc_html_e( "Changes not saved. Click \"Save\" to apply.", 'automatic-product-categories-for-woocommerce' ); ?>
                </div>
<?php
	}

	function footer() {
?>
            </main>

     </div>
</div>
<script>
    jQuery(document).ready(function($) {
        const $bpToggleBtn = $(".berrypress-toggle-sidebar");
        const $bpSidebar   = $("#berrypress-sidebar");
        const $mobileButton = $("#berrypress-toggle-menu-mobile");

        $bpToggleBtn.on("click", function() {
            $bpSidebar.toggleClass("collapsed");
        });

        $mobileButton.on("click", function() {
            $bpSidebar.toggleClass("collapsed");
        });
    });

    document.fonts.ready.then(() => {
        document.documentElement.classList.add('berrypress-font-loaded');
    });

    jQuery(document).ready(function($) {

        // Sidebar Auto Collapse on Small Screens
        function berrypress_checkSidebar() {
            if ($(window).width() < 700) {
                $(".berrypress-sidebar").addClass("collapsed");
            } else {
                $(".berrypress-sidebar").removeClass("collapsed");
            }
        }

        berrypress_checkSidebar();
        $(window).on("resize", berrypress_checkSidebar);

        // Ensure custom settings button triggers WordPress default settings link
        $('#berrypress-show-settings-link').on('click', function(event) {
            event.preventDefault();
            $('#show-settings-link').trigger('click');
        });

        // Check Table Width & Apply Class
        function berrypress_checkTableWidth() {
            $(".berrypress-table").each(function() {
                if ($(this).width() < 800) {
                    $(this).addClass("berrypress-table-small");
                } else {
                    $(this).removeClass("berrypress-table-small");
                }
            });
        }

        berrypress_checkTableWidth();
        $(window).on("resize", berrypress_checkTableWidth);

        function berrypress_adjustSidebarHeight() {
            var sidebar = document.getElementById('berrypress-sidebar');

            if (sidebar) {
                var viewportWidth = window.innerWidth;
                var viewportHeight = window.innerHeight;

                // Skip on small screens (e.g. mobile)
                if (viewportWidth < 600) {
                    $(sidebar).css('min-height', '');
                    return;
                }

                var rectTop = sidebar.getBoundingClientRect().top;

                if (Math.abs(rectTop - 32) < 2) {
                    $(sidebar).css('min-height', '');
                } else {
                    var visibleHeight = viewportHeight - rectTop;
                    $(sidebar).css('min-height', visibleHeight + 'px');
                }
            }
        }

        berrypress_adjustSidebarHeight();
        $(window).on('resize scroll', berrypress_adjustSidebarHeight); // scroll też!


        // Plugin Specific

        function berrypress_toggleConditionsAndStatus($row) {
            var $checkboxConditions = $row.find('input.php_apc_rule_conditions_enable');
            var $conditionDiv = $row.find('.php-apc-rule-edit-group-condition');
            var $actionText = $row.find('h3.php-apc-action-true');

            var $checkboxEnable = $row.find('input.php_apc_rule_enable');
            var $statusSpan = $row.prev('tr').find('span.php-apc-rule-status');
            var $triggerDiv = $row.find('.php-apc-rule-edit-group-trigger');


            if ($checkboxConditions.length > 0 && $checkboxConditions.prop('checked')) {
                $conditionDiv.show();
				$actionText.parent().next().show();
                $actionText.text(wp.i18n.__('Action if true', 'automatic-product-categories-for-woocommerce'));
            } else {
                $conditionDiv.hide();
				$actionText.parent().next().hide();
                $actionText.text(wp.i18n.__('Action', 'automatic-product-categories-for-woocommerce'));
            }

            if ($checkboxEnable.length > 0) {
                if ($checkboxEnable.prop('checked')) {
					$triggerDiv.show();
                    $statusSpan.addClass('php-apc-rule-status-enabled').text( wp.i18n.__('Triggers enabled', 'automatic-product-categories-for-woocommerce') );
                } else {
					$triggerDiv.hide();
                    $statusSpan.removeClass('php-apc-rule-status-enabled').text( wp.i18n.__('Triggers disabled', 'automatic-product-categories-for-woocommerce') );
                }
            }
        }

        $('table.php-apc-rules .php-apc-rule-edit').each(function() {
            berrypress_toggleConditionsAndStatus($(this));
        });

        $(document).on('change', '.php-apc-toggle.php_apc_rule_conditions_enable, .php-apc-toggle.php_apc_rule_enable', function() {
            var $row = $(this).closest('.php-apc-rule-edit');
            berrypress_toggleConditionsAndStatus($row);
        });


        function berrypress_showUnsavedChanges() {
            $('.php-apc-unsaved-changes').show();
            $('.berrypress-btn-save')
                .removeClass('berrypress-btn-secondary')
                .addClass('berrypress-btn-primary')
                .text('Save Changes');
        }

        $(document).on('input', 'table.php-apc-rules input[type=text], table.php-apc-rules select, table.php-apc-rules .php-apc-rule-edit-group input', function(event) { // ignore check column
            if (event.originalEvent) {
                berrypress_showUnsavedChanges();
            }
        });

        $(document).on('click','.php-apc-rule-edit .select2-container, .php-apc-add-rule, php-apc-remove-rule, table.php-apc-rules .php-apc-rule-edit-group a, table.php-apc-rules .php-apc-rule-edit-group button', function() {
            berrypress_showUnsavedChanges();
        });



    });


</script>
<?php
	}
	
	abstract function body();
	
}

add_action('admin_menu', [Page::class, 'maybeRegisterBerryPressAdminMenu'], 1);

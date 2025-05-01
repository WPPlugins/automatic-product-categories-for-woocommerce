<?php
namespace BerryPress\Admin;

abstract class Page {
	
	function render() {
		$this->header();
		if (!apply_filters('berrypress_admin_page_replace_body', false, $this)) {
			$this->body();
		}
		$this->footer();
	}
	
	function header() {

    $logo = plugin_dir_url(dirname(__DIR__)) . 'assets/img/logo.svg';
	$nav = apply_filters('berrypress_admin_page_nav', [
		[
			'link' => '?page='.rawurlencode($_GET['page']),
			'icon' => 'berrypress-icon-filter_alt',
			'title' => __('Rules', 'automatic-product-categories-for-woocommerce'),
			'active' => true
		],
        [
			'link' => '#',
			'icon' => 'berrypress-icon-settings',
			'title' => __('Settings', 'automatic-product-categories-for-woocommerce'),
			'active' => false,
            'link_id' => "berrypress-show-settings-link"
		]
	]);
?>
    <div class="berrypress-settings-container">

        <header class="berrypress-header">
            <button id="berrypress-toggle-menu-mobile" class="berrypress-btn berrypress-btn-icon" aria-label="Toggle Sidebar"><i class="berrypress-icon-menu" aria-hidden="true"></i></button>
            <a href="https://wordpress.org/plugins/automatic-product-categories-for-woocommerce/" target="_blank" class="berrypress-header-left">
                <img src="<?php
                // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                echo esc_url($logo);
                ?>" alt="Automatic Product Categories Logo">
                <span class="berrypress-logo"><?php esc_html_e( 'Automatic Product Categories', 'automatic-product-categories-for-woocommerce' ); ?></span>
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

                    <li><a href="https://berrypress.co/" target="_blank"><i class="berrypress-icon-home"></i>BerryPress Website</a></li>
                    <li><a href="https://wordpress.org/support/plugin/automatic-product-categories-for-woocommerce/reviews/" target="_blank"><i class="berrypress-icon-star"></i><?php esc_html_e( 'Leave a Review', 'automatic-product-categories-for-woocommerce' ); ?></a></li>
                    <li><a href="https://berrypress.co/docs/automatic-product-categories-for-woocommerce/" target="_blank"><i class="berrypress-icon-library_books"></i><?php esc_html_e( 'Documentation', 'automatic-product-categories-for-woocommerce' ); ?></a></li>
                    <li><a href="https://wordpress.org/support/plugin/automatic-product-categories-for-woocommerce/" target="_blank"><i class="berrypress-icon-help"></i><?php esc_html_e( 'Support', 'automatic-product-categories-for-woocommerce' ); ?></a></li>
                </ul>

                <div class="berrypress-upgrade-box">
                    <div>
                        <i class="berrypress-icon-filled berrypress-icon-lock"></i>
                        <h4><?php esc_html_e( 'Unlock More Features!', 'automatic-product-categories-for-woocommerce' ); ?></h4>
                        <ul><li><?php esc_html_e( 'Get ready for premium enhancements coming soon.', 'automatic-product-categories-for-woocommerce' ); ?></li></ul>
                        <a href="https://mailchi.mp/4294835030ba/be-the-first-to-know-when-automatic-product-categories-pro-launches" target="_blank" class="berrypress-btn berrypress-btn-primary"><?php esc_html_e( 'Stay Tuned for Pro', 'automatic-product-categories-for-woocommerce' ); ?></a>
                    </div>
                </div>
            </aside>

            <!-- Main -->
            <main id="berrypress-content" class="berrypress-content">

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
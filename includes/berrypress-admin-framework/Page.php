<?php
namespace BerryPress\Admin;

abstract class Page {
	
	function render() {
		$this->header();
		do_action('berrypress_admin_page_before_body', $this);
		$this->body();
		do_action('berrypress_admin_page_after_body', $this);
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
		]
	]);
?>
    <div class="berrypress-settings-container">

        <header class="berrypress-header">
            <a href="https://wordpress.org/support/plugin/automatic-product-categories-for-woocommerce/" target="_blank" class="berrypress-header-left">
                <img src="<?php
                // phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                echo esc_url($logo);
                ?>" alt="Automatic Product Categories Logo">
                <span class="berrypress-logo">Automatic Product Categories</span>
            </a>
            <nav class="berrypress-nav">
				<?php foreach ($nav as $navItem) { ?>
                <a<?php if ($navItem['active'] ?? false) { ?> class="active"<?php } ?> href="<?php echo(esc_url($navItem['link'])); ?>">
					<i class="<?php echo(esc_attr($navItem['icon'])); ?>"></i>
					<?php echo(esc_html($navItem['title'])); ?>
				</a>
				<?php } ?>
            </nav>
            <div class="berrypress-header-right">
                <a class="berrypress-help-btn" href="https://wordpress.org/support/plugin/automatic-product-categories-for-woocommerce/">
                    <i class="berrypress-icon-help"></i> Help
                </a>
                 <a class="berrypress-help-btn last" id="berrypress-show-settings-link">
                    <i class="berrypress-icon-settings"></i> Settings
                </a>
            </div>
        </header>

        <!--  Sidebar + Content -->
        <div class="berrypress-main">
            <!-- Sidebar -->
            <aside id="berrypress-sidebar" class="berrypress-sidebar">
                <div class="berrypress-sidebar-content">
                    <div class="berrypress-sidebar-header">
                        <h2>Rules</h2>
                        <button id="berrypress-toggle-sidebar" class="berrypress-btn berrypress-btn-icon" aria-label="Toggle Sidebar"><i class="berrypress-icon-first_page" aria-hidden="true"></i></button>
                    </div>
                    <ul class="berrypress-menu">
                        <li><a href="https://berrypress.co/" target="_blank"><i class="berrypress-icon-home"></i>BerryPress Website</a></li>
                        <li><a href="https://wordpress.org/support/plugin/automatic-product-categories-for-woocommerce/reviews/" target="_blank"><i class="berrypress-icon-star"></i>Leave a Review</a></li>
                        <li><a href="https://berrypress.co/docs/automatic-product-categories-for-woocommerce/" target="_blank"><i class="berrypress-icon-library_books"></i>Documentation</a></li>
                        <li><a href="https://wordpress.org/support/plugin/automatic-product-categories-for-woocommerce/" target="_blank"><i class="berrypress-icon-help"></i>Support</a></li>
                    </ul>
    
                    <div class="berrypress-upgrade-box">
                        <div>
                            <i class="berrypress-icon-filled berrypress-icon-lock"></i>
                            <h4>Unlock More Features!</h4>
                            <ul><li>Get ready for premium enhancements coming soon.</li></ul>
                            <a href="https://mailchi.mp/4294835030ba/be-the-first-to-know-when-automatic-product-categories-pro-launches" target="_blank" class="berrypress-btn berrypress-btn-primary">Stay Tuned for Pro</a>
                        </div>
                    </div>
                </div>
            </aside>

            <!-- Main -->
            <main id="berrypress-content" class="berrypress-content">

                <div class="berrypress-notice berrypress-error php-apc-unsaved-changes" style="display: none;">
                   <i class="berrypress-icon-warning"></i> Changes not saved. Click "Save" to apply.
                </div>
<?php
	}
	
	function footer() {
?>
            </main>

     </div>
</div>
<script>
    document.addEventListener("DOMContentLoaded", function() {
        const toggleBtn = document.getElementById("berrypress-toggle-sidebar");
        const sidebar = document.getElementById("berrypress-sidebar");

        toggleBtn.addEventListener("click", function() {
            sidebar.classList.toggle("collapsed");
        });
    });

    document.fonts.ready.then(() => {
        document.documentElement.classList.add('berrypress-font-loaded');
    });

    jQuery(document).ready(function($) {

        // Sidebar Auto Collapse on Small Screens
        function berrypress_checkSidebar() {
            if ($(window).width() < 800) {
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

        // Plugin Specific

        function berrypress_toggleConditionsAndStatus($row) {
            var $checkboxConditions = $row.find('input.php_apc_rule_conditions_enable');
            var $conditionDiv = $row.find('.php-apc-rule-edit-group-condition');

            var $checkboxEnable = $row.find('input.php_apc_rule_enable');
            var $statusSpan = $row.prev('tr').find('span.php-apc-rule-status');


            if ($checkboxConditions.length > 0 && $checkboxConditions.prop('checked')) {
                $conditionDiv.show();
            } else {
                $conditionDiv.hide();
            }

            if ($checkboxEnable.length > 0) {
                if ($checkboxEnable.prop('checked')) {
                    $statusSpan.addClass('php-apc-rule-status-enabled').text('Enabled');
                } else {
                    $statusSpan.removeClass('php-apc-rule-status-enabled').text('Disabled');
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

        $(document).on('click','.php-apc-add-rule, php-apc-remove-rule, table.php-apc-rules .php-apc-rule-edit-group a, table.php-apc-rules .php-apc-rule-edit-group button', function() {
            berrypress_showUnsavedChanges();
        });



    });


</script>
<?php
	}
	
	abstract function body();
	
}
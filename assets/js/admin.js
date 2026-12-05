/*!
This file is part of Automatic Product Categories for WooCommerce. For copyright and licensing information, please see ../../license/license.txt
*/

jQuery(document).ready(function($) {
	let toRemoveIds = [];

	$('form:has(.php-apc-rules)').on('submit', function(ev) {
		var $form = $(this);
		var $newForm = $('<form>').attr('method', 'post');
		$newForm.append( $form.find('input[name^="_"], input[name^="php_apc_"]').clone() );
		
		if (ev.originalEvent.submitter && ev.originalEvent.submitter.name) {
			$newForm.append(
				$('<input>').attr({type: 'hidden', name: ev.originalEvent.submitter.name}).val(ev.originalEvent.submitter.value)
			);
		}

		var $rows = $form.find('tbody > tr');
		for (var i = 0; i < $rows.length; i += 3) {
			$newForm.append(
				$('<input>').attr({type: 'hidden', name: 'php_apc_chunks[]'}).val( $rows.eq(i).add($rows.eq(i + 1)).find(':input').serialize() )
			);
		}

		if (toRemoveIds.length > 0) {
			$newForm.append(
				$('<input>').attr({type: 'hidden', name: 'php_apc_to_remove_ids'}).val(toRemoveIds.join(',') )
			);
		}

		$('.php-apc-unsaved-changes').hide();
		$newForm.appendTo(document.body).submit().remove();

		return false;
	});
	
	$('.php-apc-remove-rules').on('click', function() {
		var $toRemove = $('.php-apc-rules tbody > tr:has(.check-column :checked)');
		toRemoveIds = toRemoveIds.concat(
			$toRemove.next().find('.php_apc_rule_conditions_id')
			.map(function() {
				return $( this ).val();
			})
			.get()
		);
		$toRemove.next().remove();
		$toRemove.next().remove();
		$toRemove.remove();
		$('.php-apc-unsaved-changes').show();
	});

	$(window).on('beforeunload', function(ev) {
		if ($('.php-apc-unsaved-changes:visible').length) {
			ev.preventDefault();
		}
	});
	
	$('.php-apc-add-rule').on('click', function() {
		$('.php-apc-rules tbody > tr.no-items:first').hide();
		var $templateRow = $('.php-apc-rules tbody > .php-apc-template').last().next();
		var $newRow = $templateRow.add($templateRow.prev()).add($templateRow.prev().prev());
		$newRow = $newRow.clone().removeClass('php-apc-template');
		
		$newRow.eq(0).find(':checkbox').prop('checked', false);
		$newRow.find('.php-apc-list-conditions, .php-apc-list-actions').empty();
		var newRuleId = -1;
		$('.php-apc-rules input[data-rule-id]').each( function() {
			if ($(this).attr('data-rule-id') <= newRuleId) {
				newRuleId = $(this).attr('data-rule-id') - 1;
			}
		} );
		$newRow.find('input[data-rule-id]:first').attr('data-rule-id', newRuleId);
		$newRow.find('[name^="php_apc["]').each(function() {
			var fieldName = $(this).attr('name');
			$(this).attr('name', 'php_apc[r' + newRuleId + ']' + fieldName.substring(fieldName.indexOf(']') + 1));
		});
		$newRow.find('label[for^="php_apc_rule_0_"]').each(function() {
			var oldId = $(this).attr('for');
			var newId = 'php_apc_rule_' + newRuleId + oldId.substring(14);
			$(this).attr('for', newId);
			$newRow.find('#' + oldId).attr('id', newId);
		});
		$templateRow.after($newRow);
		initRow($newRow);
		$newRow.trigger('click');
	});
	
	$('#php-apc-admin-page-body-main')
		.on('click', '.php-apc-run-rule, .php-apc-run-rules', function() {
			var $button = $(this).addClass('berrypress-btn-loading');
			
			function onFail() {
				alert( wp.i18n.__('Something went wrong while running a rule.', 'automatic-product-categories-for-woocommerce') );
				removeProgressBar();
				$button.removeClass('berrypress-btn-loading');
			}

			// each rule is a pair of rows: the main row holds the name, the next one the settings
			var $ruleRows = $button.hasClass('php-apc-run-rules') ? $('.php-apc-rules tr:has(.check-column :checked)') : $button.closest('tr');
			var baseRequest = wp.hooks.applyFilters('php-apc-run-rules', $ruleRows.add($ruleRows.next()).find(':input').add( $button.closest('form').find('input[name="_wpnonce"]') ).serialize() + '&action=php_apc_run_rule');
			
			// Create and display progress bar
			var $progressContainer = $('<div>')
				.addClass('php-apc-progress-container');
			
			var $progressLabel = $('<div>')
				.addClass('php-apc-progress-label')
				.text(wp.i18n.__('Processing products...', 'automatic-product-categories-for-woocommerce'));
			
			var $progressBarWrapper = $('<div>')
				.addClass('php-apc-progress-wrapper');
			
			var $progressBar = $('<progress>')
				.addClass('php-apc-progress-bar');
			
			var $progressText = $('<div>')
				.addClass('php-apc-progress-text')
				.text('0 / 0');
			
			$progressBarWrapper.append($progressBar);
			$progressContainer.append($progressLabel, $progressBarWrapper, $progressText);
			$('body').append($progressContainer);
			
			function removeProgressBar() {
				$progressContainer.remove();
			}
			
			function updateProgressBar(processed, total) {
				// Ensure values are integers to prevent injection
				processed = parseInt(processed) || 0;
				total = parseInt(total) || 0;
				
				$progressBar.val(total > 0 ? Math.min((processed / total), 1) : 0);
				$progressText.text(processed + ' / ' + total);
			}
			
			function processBatch(offset, productsTotal, lastResponse) {
				var requestData = wp.hooks.applyFilters('php-apc-run-rules-batch-request', baseRequest + '&offset=' + offset, offset, productsTotal, lastResponse);
				
				$.post(
					ajaxurl,
					requestData,
					function(response) {
						wp.hooks.doAction('php-apc-ran-rules', response, requestData);
						
						if (response.success && response.data) {
							var processed = response.data.productsProcessed || 0;
							var total = response.data.productsTotal || 0;
							
							updateProgressBar(processed, total);
							
							// Check if there are more products to process
							if (processed < total) {
								processBatch(processed, total, response);
							} else {
								$button.removeClass('berrypress-btn-loading').addClass('berrypress-btn-success');
								setTimeout(function() {
									$button.removeClass('berrypress-btn-success');
									removeProgressBar();
								}, 2000);
							}
						} else {
							onFail();
						}
					},
					'json'
				)
				.fail(function() {
					onFail();
					$button.removeClass('berrypress-btn-loading');
				});
			}
			
			processBatch(0, 0, null);
		})
		.on('click', '.php-apc-remove-rule', function() {
			var $row = $(this).closest('tr');
			toRemoveIds = toRemoveIds.concat(
				$row.next().find('.php_apc_rule_conditions_id')
					.map(function() {
						return $( this ).val();
					})
					.get()
			);
			$row.next().remove();
			$row.next().remove();
			$row.remove();
			$('.php-apc-unsaved-changes').show();
		})
		.on('click', '.php-apc-add-condition', function() {
			var $thisLi = $(this).parent();
			var $conditionSelectLi = $thisLi.prev('li').clone();
			
			var conditionId = null, fieldName;
			$conditionSelectLi.find('.php-apc-condition-select, .php-apc-condition-object-select').each(function() {
				fieldName = $(this).attr('name');
				if (conditionId === null) {
					conditionId = parseInt(fieldName.substring(fieldName.lastIndexOf('[') + 1, fieldName.length - 1)) + 1;
				}
				$(this).attr('name', fieldName.substring(0, fieldName.lastIndexOf('[')) + '[' + conditionId + ']');
			});
			
			
			$conditionSelectLi.insertBefore($thisLi);
			
			var $conditionSelect = $conditionSelectLi.find('.php-apc-condition-select');
			$conditionSelect.val( $conditionSelect.children().first().val() ).trigger('change');
		})
		.on('click', '.php-apc-remove-condition', function() {
			 if ($(this).closest('tr').find('.php-apc-list-conditions > li:not(:last-child)').length > 1) {
				$(this).parent().remove();
			} else {
				alert( wp.i18n.__('This rule must have at least one condition.', 'automatic-product-categories-for-woocommerce') );
			}
		})
		.on('click', '.php-apc-add-action', function() {
			var $thisLi = $(this).parent();
			var $li = $thisLi.closest('tr').find('.php-apc-list-actions > li:not(:last-child)').first().clone().insertBefore($thisLi);
			
			if ($li.closest('.php-apc-list-actions-false').length) {
				var actionType = '[actions_false]', actionTypeNot = '[actions]';
			} else {
				var actionType = '[actions]', actionTypeNot = '[actions_false]';
			}
			
			var conditionId = null, fieldName, $prevLi = $li.prev();
			$li.find('select').each(function() {
				var $field = $(this);
				fieldName = $field.attr('name');
				if (conditionId === null) {
					if ($prevLi.length) {
						var prevFieldName = $prevLi.find('select').attr('name');
						conditionId = parseInt(prevFieldName.substring(prevFieldName.lastIndexOf('[') + 1, prevFieldName.length - 1)) + 1;
					} else {
						conditionId = 0;
					}
				}
				$field.attr('name', fieldName.substring(0, fieldName.lastIndexOf('[')).replace(actionTypeNot, actionType) + '[' + conditionId + ']');
				$field.val( $field.children().first().val() ).trigger('change');
			});
			
		})
		.on('click', '.php-apc-remove-action', function() {
			if ($(this).closest('tr').find('.php-apc-list-actions > li:not(:last-child)').length > 1) {
				$(this).parent().remove();
			} else {
				alert( wp.i18n.__('This rule must have at least one action.', 'automatic-product-categories-for-woocommerce') );
			}
		});
	
	
	function initRow($row) {
		$row = $row.add($row.next());
		
		var ruleId = $row.find('input[data-rule-id]:first').attr('data-rule-id');
		
		var $conditionsList = $row.find('.php-apc-list-conditions');
		
		var selectedConditions = $conditionsList.attr('data-json');
		selectedConditions = selectedConditions && selectedConditions.length ? JSON.parse(selectedConditions) : [ ['title', 'exact', ''] ];
		
		for (var i = 0; i < selectedConditions.length; ++i) {
			var $conditionObjectSelect = $('<select>').addClass('php-apc-condition-object-select').attr('name', 'php_apc[r' + ruleId + '][conditions][condition_object][' + i + ']').append(
				[['product', 'Product']].map( function(conditionObject) {
					return $('<option>').attr('value', conditionObject[0]).text(conditionObject[1]);
				} )
			);
			
			var $conditionSelect = $('<select>').addClass('php-apc-condition-select').attr('name', 'php_apc[r' + ruleId + '][conditions][condition][' + i + ']').append(
				Object.entries(window.php_auto_productcats.conditions).map( function(condition) {
					return $('<option>').attr({value: condition[0], disabled: condition[1].disabled ?? false}).text(condition[1].title);
				} )
			);
			$conditionsList.append(
				$('<li>').append(
					$('<i>').addClass('berrypress-icon-drag-indicator php-apc-drag-handle'),
					$conditionObjectSelect,
					$conditionSelect,
					$('<button>').attr('type', 'button')
						.addClass('berrypress-btn-icon php-apc-remove-condition')
						.append($('<i>').addClass('berrypress-icon-close'))
						.append($('<span>').addClass('berrypress-visually-hidden').text(wp.i18n.__('Remove', 'automatic-product-categories-for-woocommerce')))
				)
			);
			
			var $conditionLi = $conditionSelect.parent();
			$conditionSelect.val(selectedConditions[i][0]).trigger('change');
			$conditionLi.find('select[name$="[match][' + i + ']"]:first').val(selectedConditions[i][1]).trigger('change');
			$conditionLi.find(':input[name$="[value][' + i + '][]"]:first').val(selectedConditions[i][2][0]).trigger('change');
			if (selectedConditions[i][2].length > 1) {
				var $value2Inputs = $conditionLi.find(':input[name$="[value2][' + i + '][]"]');
				if ($value2Inputs.length > 1 && !$value2Inputs.first().is('select')) {
					// Several text inputs share value2 (e.g. meta field "between"): fill them in order
					$value2Inputs.each(function(j) {
						$(this).val(selectedConditions[i][2][1][j] ?? '');
					}).trigger('change');
				} else {
					$value2Inputs.first().val(selectedConditions[i][2][1]).trigger('change');
				}
			}
		}
		
		$conditionsList.append(
			$('<li>').append(
				$('<button>').attr('type', 'button').addClass('berrypress-link php-apc-add-condition berrypress-btn-reset').text( wp.i18n.__('Add Condition', 'automatic-product-categories-for-woocommerce') )
			)
		);
		
		$conditionsList.sortable({
			handle: '.php-apc-drag-handle',
			items: '> li:not(:last-child)',
			placeholder: 'ui-sortable-placeholder',
			axis: 'y',
			tolerance: 'pointer',
			update: function() {
				$('.php-apc-unsaved-changes').show();
			}
		});
		
		$row.find('.php-apc-list-actions').each(function() {
			var $actionsList = $(this);
			var selectedActions = $actionsList.attr('data-json');
			var fieldsKey = $actionsList.hasClass('php-apc-list-actions-false') ? 'actions_false' : 'actions';
			selectedActions = selectedActions ? JSON.parse(selectedActions) : ((fieldsKey == 'actions' && !$row.find('.php-apc-list-actions-false').attr('data-json')) ? [{}] : []);
			
			for (var i = 0; i < selectedActions.length; ++i) {
				var $actionSelect = $('<select>').addClass('php-apc-select-action')
										.attr('name', 'php_apc[r' + ruleId + '][' + fieldsKey + '][action][' + i + ']')
										.append(
											Object.entries(window.php_auto_productcats.actions).map(function(item) {
												return $('<option>').attr('value', item[0]).text(item[1].title);
											})
										);
				
				var $itemSelect = $('<select>').attr('name', 'php_apc[r' + ruleId + '][' + fieldsKey + '][itemId][' + i + ']');
				
				var $newAction = $('<li>').append(
					$actionSelect,
					$itemSelect,
					$('<button>').attr('type', 'button').addClass('berrypress-btn-icon php-apc-remove-action')
						.append($('<i>').addClass('berrypress-icon-close'))
						.append($('<span>').addClass('berrypress-visually-hidden').text(wp.i18n.__('Remove', 'automatic-product-categories-for-woocommerce')))
				);
				$actionsList.append($newAction);
				
				$actionSelect.val(selectedActions[i].action ?? $actionSelect.children().first().val()).trigger('change');
				$itemSelect.val(selectedActions[i].itemId ?? $itemSelect.children().first().val()).trigger('change');
			}
			
			
			$actionsList.append(
				$('<li>').append(
					$('<button>').attr('type', 'button').addClass('berrypress-link php-apc-add-action berrypress-btn-reset').text( wp.i18n.__('Add Action', 'automatic-product-categories-for-woocommerce') )
				)
			);
		});
		
		$row.trigger('berrypress_apc:rule');
	}
	
	$(document.body).on('click', '.php-apc-rules tr:has(.php-apc-settings-toggle)', function(ev) {
		if ( $(ev.target).is('.php-apc-settings-toggle, .php-apc-settings-toggle *, :not(input, button, button *)') ) {
			var $row = $(this), newState = !$row.hasClass('php-apc-active');
			$row.add($row.next()).toggleClass('php-apc-active', newState);
			
			$row.find('h2').text(
				$row.find('.php-apc-field-rule-name').toggleClass('hidden', !newState).val()
			).toggleClass('hidden', newState);
		}
	});
	
	$(document.body).on('change', '.php-apc-rules .php-apc-select-action', function() {
		$(this).next().empty().append(
			Object.entries(window.php_auto_productcats.actions[$(this).val()].items).map(function(item) {
				return $('<option>').attr('value', item[0]).text(item[1]);
			})
		);
		$(this).trigger('berrypress_apc:action_select');
	});
	
	$(document.body).on('change', '.php-apc-rules .php-apc-condition-select', function() {
		var $this = $(this);
		var fieldName = $this.attr('name');
		ruleId = fieldName.substring(8, fieldName.indexOf(']'));
		conditionId = fieldName.substring(fieldName.lastIndexOf('[') + 1, fieldName.length - 1);
		
		var allRuleConditionNotes = [];
		$this.closest('fieldset').find('.php-apc-condition-select').each(function() {
			allRuleConditionNotes.push( '.php-apc-condition-note-' + $(this).val() );
		});
		
		$this.closest('fieldset').find('.php-apc-condition-note').addClass('hidden').filter(allRuleConditionNotes.join()).removeClass('hidden');
		
		var condition = window.php_auto_productcats.conditions[$this.val()];
		$this.siblings(':not(button,:first-child,.php-apc-condition-object-select)').remove();
		
		var subControls = [];
		
		if (condition) {
			switch (condition.type) {
				case 'string':
					// translators: %s = match type (example: "is exactly")
					var caseInsensitiveLabel = wp.i18n.__('%s (case-insensitive)', 'automatic-product-categories-for-woocommerce');
					subControls.push(
						$('<select>').attr('name', 'php_apc[' + ruleId + '][conditions][match][' + conditionId + ']').append(
							[
								['exact', wp.i18n.__('is exactly', 'automatic-product-categories-for-woocommerce')],
								['exacti', caseInsensitiveLabel.replace('%s', wp.i18n.__('is exactly', 'automatic-product-categories-for-woocommerce'))],
								['notexact', wp.i18n.__('is not exactly', 'automatic-product-categories-for-woocommerce')],
								['notexacti', caseInsensitiveLabel.replace('%s', wp.i18n.__('is not exactly', 'automatic-product-categories-for-woocommerce'))],
								['contains', wp.i18n.__('contains', 'automatic-product-categories-for-woocommerce')],
								['containsi', caseInsensitiveLabel.replace('%s', wp.i18n.__('contains', 'automatic-product-categories-for-woocommerce'))],
								['notcontains', wp.i18n.__('does not contain', 'automatic-product-categories-for-woocommerce')],
								['notcontainsi', caseInsensitiveLabel.replace('%s', wp.i18n.__('does not contain', 'automatic-product-categories-for-woocommerce'))],
							].map( function(option) {
								return $('<option>').attr('value', option[0]).text(option[1]);
							} )
						),
						$('<input>').attr({
							type: 'text',
							name: 'php_apc[' + ruleId + '][conditions][value][' + conditionId + '][]'
						}),
						$('<input>').attr({
							type: 'hidden',
							name: 'php_apc[' + ruleId + '][conditions][value2][' + conditionId + '][]'
						})
					);
					break;
				case 'item_string':
					// translators: %s = match type (example: "is exactly")
					var caseInsensitiveLabel = wp.i18n.__('%s (case-insensitive)', 'automatic-product-categories-for-woocommerce');
					subControls.push(
						$('<select>').attr('name', 'php_apc[' + ruleId + '][conditions][match][' + conditionId + ']').append(
							[
								['exact', wp.i18n.__('include', 'automatic-product-categories-for-woocommerce')],
								['exacti', caseInsensitiveLabel.replace('%s', wp.i18n.__('include', 'automatic-product-categories-for-woocommerce'))],
								['notexact', wp.i18n.__('do not include', 'automatic-product-categories-for-woocommerce')],
								['notexacti', caseInsensitiveLabel.replace('%s', wp.i18n.__('do not include', 'automatic-product-categories-for-woocommerce'))],
								['contains', wp.i18n.__('include one or more containing', 'automatic-product-categories-for-woocommerce')],
								['containsi', caseInsensitiveLabel.replace('%s', wp.i18n.__('include one or more containing', 'automatic-product-categories-for-woocommerce'))],
								['notcontains', wp.i18n.__('do not include any containing', 'automatic-product-categories-for-woocommerce')],
								['notcontainsi', caseInsensitiveLabel.replace('%s', wp.i18n.__('do not include any containing', 'automatic-product-categories-for-woocommerce'))],
							].map( function(option) {
								return $('<option>').attr('value', option[0]).text(option[1]);
							} )
						),
						$('<input>').attr({
							type: 'text',
							name: 'php_apc[' + ruleId + '][conditions][value][' + conditionId + '][]'
						}),
						$('<input>').attr({
							type: 'hidden',
							name: 'php_apc[' + ruleId + '][conditions][value2][' + conditionId + '][]'
						})
					);
					break;
				case 'number':
				case 'currency':
					var $value2 = $('<input>').attr({
						type: 'text',
						name: 'php_apc[' + ruleId + '][conditions][value2][' + conditionId + '][]'
					}).addClass('hidden');
					subControls.push(
						$('<select>').attr('name', 'php_apc[' + ruleId + '][conditions][match][' + conditionId + ']').append(
							[
								['exact', wp.i18n.__('is exactly', 'automatic-product-categories-for-woocommerce')],
								['notexact', wp.i18n.__('is not exactly', 'automatic-product-categories-for-woocommerce')],
								['>', wp.i18n.__('greater than', 'automatic-product-categories-for-woocommerce')],
								['>=', wp.i18n.__('greater than or equal to', 'automatic-product-categories-for-woocommerce')],
								['<', wp.i18n.__('less than', 'automatic-product-categories-for-woocommerce')],
								['<=', wp.i18n.__('less than or equal to', 'automatic-product-categories-for-woocommerce')],
								['between', wp.i18n.__('between', 'automatic-product-categories-for-woocommerce')],
								['notbetween', wp.i18n.__('not between', 'automatic-product-categories-for-woocommerce')],
							].map( function(option) {
								return $('<option>').attr('value', option[0]).text(option[1]);
							} )
						).on('change', function() {
							$value2.toggleClass('hidden', ['between', 'notbetween'].indexOf($(this).val()) == -1);
						}),
						$('<input>').attr({
							type: 'text',
							name: 'php_apc[' + ruleId + '][conditions][value][' + conditionId + '][]'
						}),
						$value2
					);
					break;
				case 'number_exact':
					subControls.push(
						$('<input>').attr({
							type: 'text',
							name: 'php_apc[' + ruleId + '][conditions][value][' + conditionId + '][]'
						}),
						$('<input>').attr({
							type: 'hidden',
							name: 'php_apc[' + ruleId + '][conditions][match][' + conditionId + ']',
							value: ''
						}),
						$('<input>').attr({
							type: 'hidden',
							name: 'php_apc[' + ruleId + '][conditions][value2][' + conditionId + '][]',
							value: ''
						})
					);
					break;
				case 'select':
					var entries = Object.entries(condition.options);
					subControls.push(
						$('<select>').attr({
								name: 'php_apc[' + ruleId + '][conditions][value][' + conditionId + '][]',
								className: 'php-apc-condition-select'
						}).append(
							entries.map( function(option) {
								return $('<option>').attr('value', option[0]).text(option[1]);
							} )
						),
						$('<input>').attr({
							type: 'hidden',
							name: 'php_apc[' + ruleId + '][conditions][value2][' + conditionId + '][]'
						}),
						$('<input>').attr({
							type: 'hidden',
							name: 'php_apc[' + ruleId + '][conditions][match][' + conditionId + ']'
						})
					);
					break;
				case 'searchable_select':
					var searchableMatchOptions = wp.hooks.applyFilters('php-apc-list-match-options', [
						['', wp.i18n.__('is', 'automatic-product-categories-for-woocommerce')],
						['not', wp.i18n.__('is not', 'automatic-product-categories-for-woocommerce')],
					], 'searchable_select');
					var $searchableMatchSelect = $('<select>').attr('name', 'php_apc[' + ruleId + '][conditions][match][' + conditionId + ']').addClass('php-apc-list-match-select').append(
						searchableMatchOptions.map( function(option) {
							return $('<option>').attr('value', option[0]).text(option[1]);
						} )
					);
					var $searchableValueSelect = $('<select>').attr({
						name: 'php_apc[' + ruleId + '][conditions][value][' + conditionId + '][]',
						multiple: true
					}).addClass('php-apc-searchable-select').append(
						Object.entries(condition.options).map( function(option) {
							return $('<option>').attr('value', option[0]).text(option[1]);
						} )
					);
					subControls.push(
						$searchableMatchSelect,
						$searchableValueSelect,
						$('<input>').attr({
							type: 'hidden',
							name: 'php_apc[' + ruleId + '][conditions][value2][' + conditionId + '][]'
						}),
						$('<a>').attr({'href': '#', 'data-tooltip': wp.i18n.__('You can select multiple values. "is" matches if the product has at least one of the selected values. "is not" matches if the product has none of the selected values.', 'automatic-product-categories-for-woocommerce')}).addClass('berrypress-doc-note').append($('<span>').addClass('berrypress-visually-hidden').text(wp.i18n.__('Note', 'automatic-product-categories-for-woocommerce')), $('<i>').addClass('berrypress-icon-info')).on('click', function(e) { e.preventDefault(); })
					);
					break;
				case 'secondary_select':
					var secondaryMatchOptions = wp.hooks.applyFilters('php-apc-list-match-options', [
						['', wp.i18n.__('is', 'automatic-product-categories-for-woocommerce')],
						['not', wp.i18n.__('is not', 'automatic-product-categories-for-woocommerce')],
					], 'secondary_select');
					subControls.push(
						$('<select>').attr({
								name: 'php_apc[' + ruleId + '][conditions][value][' + conditionId + '][]'
						}).append(
							Object.entries(condition.options).map( function(option) {
								return $('<option>').attr('value', option[0]).text(option[1].title);
							} )
						).addClass('php-apc-secondary-select'),
						$('<select>').attr('name', 'php_apc[' + ruleId + '][conditions][match][' + conditionId + ']').addClass('php-apc-list-match-select').append(
							secondaryMatchOptions.map( function(option) {
								return $('<option>').attr('value', option[0]).text(option[1]);
							} )
						),
						$('<a>').attr({'href': '#', 'data-tooltip': wp.i18n.__('You can select multiple values. "is" matches if the product has at least one of the selected values. "is not" matches if the product has none of the selected values.', 'automatic-product-categories-for-woocommerce')}).addClass('berrypress-doc-note').append($('<span>').addClass('berrypress-visually-hidden').text(wp.i18n.__('Note', 'automatic-product-categories-for-woocommerce')), $('<i>').addClass('berrypress-icon-info')).on('click', function(e) { e.preventDefault(); })
					);
					break;
				case 'secondary_string':
					var caseInsensitiveLabel = wp.i18n.__('%s (case-insensitive)', 'automatic-product-categories-for-woocommerce');
					var toOption = function(option) {
						return $('<option>').attr('value', option[0]).text(option[1]);
					};
					var $secondaryStringMatchSelect = $('<select>').attr('name', 'php_apc[' + ruleId + '][conditions][match][' + conditionId + ']');
					var textMatchOptions = [
						['exact', wp.i18n.__('is exactly', 'automatic-product-categories-for-woocommerce')],
						['exacti', caseInsensitiveLabel.replace('%s', wp.i18n.__('is exactly', 'automatic-product-categories-for-woocommerce'))],
						['notexact', wp.i18n.__('is not exactly', 'automatic-product-categories-for-woocommerce')],
						['notexacti', caseInsensitiveLabel.replace('%s', wp.i18n.__('is not exactly', 'automatic-product-categories-for-woocommerce'))],
						['contains', wp.i18n.__('contains', 'automatic-product-categories-for-woocommerce')],
						['containsi', caseInsensitiveLabel.replace('%s', wp.i18n.__('contains', 'automatic-product-categories-for-woocommerce'))],
						['notcontains', wp.i18n.__('does not contain', 'automatic-product-categories-for-woocommerce')],
						['notcontainsi', caseInsensitiveLabel.replace('%s', wp.i18n.__('does not contain', 'automatic-product-categories-for-woocommerce'))],
					].map(toOption);
					// Second number for "between" / "not between"; only used by numeric match types
					var $secondaryStringValueMax = $('<input>').attr({
						type: 'text',
						name: 'php_apc[' + ruleId + '][conditions][value2][' + conditionId + '][]'
					}).addClass('hidden');

					if (condition.numeric_match_types) {
						// Meta field: text and number operators in two groups
						$secondaryStringMatchSelect.append(
							$('<optgroup>').attr('label', wp.i18n.__('Text', 'automatic-product-categories-for-woocommerce')).append(textMatchOptions),
							$('<optgroup>').attr('label', wp.i18n.__('Number', 'automatic-product-categories-for-woocommerce')).append(
								[
									['==', wp.i18n.__('equals', 'automatic-product-categories-for-woocommerce')],
									['!=', wp.i18n.__('does not equal', 'automatic-product-categories-for-woocommerce')],
									['>', wp.i18n.__('greater than', 'automatic-product-categories-for-woocommerce')],
									['>=', wp.i18n.__('greater than or equal to', 'automatic-product-categories-for-woocommerce')],
									['<', wp.i18n.__('less than', 'automatic-product-categories-for-woocommerce')],
									['<=', wp.i18n.__('less than or equal to', 'automatic-product-categories-for-woocommerce')],
									['between', wp.i18n.__('between', 'automatic-product-categories-for-woocommerce')],
									['notbetween', wp.i18n.__('not between', 'automatic-product-categories-for-woocommerce')],
								].map(toOption)
							)
						).on('change', function() {
							$secondaryStringValueMax.toggleClass('hidden', ['between', 'notbetween'].indexOf($(this).val()) == -1);
						});
					} else {
						$secondaryStringMatchSelect.append(textMatchOptions);
					}

					subControls.push(
						$('<select>').attr('name', 'php_apc[' + ruleId + '][conditions][value][' + conditionId + '][]').append(
							Object.entries(condition.options).map( toOption )
						).addClass('php-apc-secondary-string-select'),
						$secondaryStringMatchSelect,
						$('<input>').attr({
							type: 'text',
							name: 'php_apc[' + ruleId + '][conditions][value2][' + conditionId + '][]'
						}),
						$secondaryStringValueMax
					);
					break;
				
			}
			
			if (condition.note) {
				subControls.push(
					$('<a>')
						.attr({
							href: condition.documentation || '#',
							target: '_blank',
							'data-tooltip': condition.note
						})
						.addClass('berrypress-doc-note')
						.append(
							$('<span>')
								.addClass('berrypress-visually-hidden')
								.text(wp.i18n.__('Note', 'automatic-product-categories-for-woocommerce'))
						)
						.append(
							$('<i>')
								.addClass('berrypress-icon-info')
						)
				);
			}
			
			$this.after(subControls);
			$this.siblings('.php-apc-searchable-select').each(function() {
				var $sel = $(this);
				if ($.fn.selectWoo) {
					$sel.wrap('<div class="berrypress-multiple-dropdown-container berrypress-multiple-dropdown-container-sm"></div>');
				$sel.selectWoo({dropdownCssClass: 'berrypress-multiple-dropdown berrypress-apc-cond-select2-multiple-dropdown'});
				}
			});
			$this.siblings('.php-apc-secondary-select').trigger('change');
		}
	});
	
	
	$(document.body).on('change', '.php-apc-rules .php-apc-secondary-select', function() {
		var $this = $(this);
		var fieldName = $this.attr('name');
		ruleId = fieldName.substring(8, fieldName.indexOf(']'));
		conditionId = fieldName.substring(fieldName.lastIndexOf('[', fieldName.length - 3) + 1, fieldName.length - 3);
		
		$this.siblings('.berrypress-multiple-dropdown-container').remove();
		$this.siblings('select[multiple]').remove();
		var subCondition = window.php_auto_productcats.conditions[$this.prev().val()].options[$this.val()];
		
		var $value2Select = $('<select>').attr({
			name: 'php_apc[' + ruleId + '][conditions][value2][' + conditionId + '][]',
			multiple: true
		}).addClass('php-apc-searchable-select').append(
			Object.entries(subCondition.options).map( function(option) {
				return $('<option>').attr('value', option[0]).text(option[1]);
			} )
		).insertAfter($this.next('select'));
		if ($.fn.selectWoo) {
			$value2Select.wrap('<div class="berrypress-multiple-dropdown-container berrypress-multiple-dropdown-container-sm"></div>');
			$value2Select.selectWoo({dropdownCssClass: 'berrypress-multiple-dropdown berrypress-apc-cond-select2-multiple-dropdown'});
		}
	});
	
	$('.php-apc-rules tbody tr:not(.php-apc-template,.php-apc-rule-edit,.hidden)').each(function() {
		initRow($(this));
	});
});

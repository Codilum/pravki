<?php
require_once 'auth_utils.php';

$auth = requireAuth('page');
$currentUser = $auth['user'];
$conn = $auth['conn'];
$isAdmin = isAdmin($currentUser);
$currentUserRoleLabel = $isAdmin ? 'Администратор' : 'Пользователь';
$userList = [];
$userResult = pg_query($conn, 'SELECT userid, userlogin FROM users ORDER BY userlogin');
if ($userResult) {
	while ($userRow = pg_fetch_assoc($userResult)) {
		$userList[] = [
			'userid' => (int)$userRow['userid'],
			'userlogin' => $userRow['userlogin']
		];
	}
}

$todayDate = date("Y-m-d");
$userTodaySavesQuery = "SELECT COUNT(*) FROM calls WHERE calls.userid = " . (int)$currentUser['userid'] . " AND calls.updated_at::date = '$todayDate'";
$userTodaySavesResult = pg_query($conn, $userTodaySavesQuery);
$userTodaySavesInitial = $userTodaySavesResult ? (int)pg_fetch_array($userTodaySavesResult)[0] : 0;

$mode = isset($_GET['mode']) ? $_GET['mode'] : 'dates';
?>
<!DOCTYPE html>
<html>
<head>
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<meta http-equiv="Cache-control" content="no-cache">
	<title>База данных</title>

	<link href="style.css" media="all" rel="Stylesheet" type="text/css" />
	<link href="jquery-ui.css" media="all" rel="Stylesheet" type="text/css">

	<script src="jquery.min.js" type="text/javascript"></script>
	<script src="jquery.maskedinput.js" type="text/javascript"></script>
	<script src="jquery-ui.js" type="text/javascript"></script>
	<script>
		window.availableUsers = <?php echo json_encode($userList, JSON_UNESCAPED_UNICODE); ?>;
		window.currentUserId = <?php echo (int)$currentUser['userid']; ?>;
	</script>
	<style>
		#ui-datepicker-div{
			z-index: 21 !important;
		}
		#comment, #edit-comment{
			resize: none;      /* убирает ручное растягивание */
			overflow: hidden;  /* убирает ползунок */
			min-height: 40px;  /* стартовая высота */
			box-sizing: border-box;
		}
	</style>
</head>
<body>
	<script>
	$(document).ready(function() {
		let page = 1;
		let params = (new URL(document.location)).searchParams;
		let site = params.get('search');
		let phone = params.get('phone');
		let viewMode = params.get('mode') || 'dates';
		let sitePage = parseInt(params.get('site_page') || '1', 10);
		let universalLoad = params.get('universal');
		if (site) {
			document.getElementById("site").value = site;
		}
		if (phone) {
			document.getElementById("phone").value = phone;
		}
		if (universalLoad) {
			document.getElementById("universal-search").value = universalLoad;
		}
		if (!Number.isNaN(sitePage)) {
			sitePage = Math.max(sitePage, 1);
		} else {
			sitePage = 1;
		}
		updateModeButtons(viewMode);
		refreshNotificationBell();
		loadNotifications();
		populateAssignmentMenus();
		scrollToHighlight();

		$("#phone").mask("+7 (999) 999-99-99");

		$("#phone").on("focus mouseenter", function() {
			let val = $(this).val();
			if (val === "" || val === "+7 (___) ___-__-__") {
				$(this).val("+7 ");
				// Move cursor to the end
				let el = this;
				setTimeout(function() {
					el.setSelectionRange(3, 3);
				}, 1);
			}
		});

		$("#phone").on("keydown", function(e) {
			let val = $(this).val();
			// If cursor is at the beginning and user tries to type 7, 8 or +
			if (this.selectionStart <= 3) {
				if (e.key === "7" || e.key === "8" || e.key === "+") {
					e.preventDefault();
				}
			}
		});
		function autoGrow(el){
			el.style.height = 'auto';
			el.style.height = el.scrollHeight + 'px';
		}

		// Растягивать при вводе (печать, вставка, удаление)
		$(document).on('input', '#comment, #edit-comment', function(){
			autoGrow(this);
		});

		// Проставить высоту сразу (если текст уже есть)
		autoGrow(document.getElementById('comment'));
		autoGrow(document.getElementById('edit-comment'));
		$( function() {
			$("#datepicker").datepicker({
				dateFormat: "dd M yy",
				firstDay: 1,
				dayNamesMin: [ "Вс", "Пн", "Вт", "Ср", "Чт", "Пт", "Сб" ],
				monthNames: [ "Январь", "Февраль", "Март", "Апрель", "Май", "Июнь", "Июль","Август", "Сентябрь", "Октябрь", "Ноябрь", "Декабрь" ],
				beforeShow: function(input, inst) {
					setTimeout(function() {
						let $input = $(input);
						let dp = inst.dpDiv;
						let inputOffset = $input.offset();
						let dpWidth = dp.outerWidth();
						let dpHeight = dp.outerHeight();
						let viewportWidth = $(window).width();
						let viewportHeight = $(window).height();
						let scrollTop = $(window).scrollTop();

						let left = inputOffset.left;
						let top = inputOffset.top + $input.outerHeight();
						const gutter = 8;

						if (left + dpWidth > viewportWidth - gutter) {
							left = Math.max(gutter, viewportWidth - dpWidth - gutter);
						}

						if (top + dpHeight > scrollTop + viewportHeight - gutter) {
							top = inputOffset.top - dpHeight - gutter;
						}

						dp.css({ top: top + "px", left: left + "px" });
					}, 0);
				}
			});
			$("#datepicker").datepicker( $.datepicker.regional[ "ru" ] )
		} );
		$("#btn").click(
			function(){
				let site = document.getElementById("site").value;
				sendAjaxForm('sendForm', 'send_query.php', site, page);
				return false; 
			}
		);
		$("#find-phone-button").click(
			function(){
				let phone = cleanPhone(document.getElementById("phone").value);
				let state = getControlState();
				loadData({
					phone: phone,
					page: 1,
					mode: state.mode,
					sitePage: 1,
					authorId: getUrlState().authorId
				});
				return false; 
			}
		);
		$("#find-site-button").click(
			function(){
				let siteInput = document.getElementById("site").value;
				let search = extractDomain(siteInput);
				let state = getControlState();
				loadData({
					search: search,
					page: 1,
					mode: state.mode,
					sitePage: 1,
					authorId: getUrlState().authorId
				});
				return false; 
			}
		);

		function extractDomain(input) {
			if (!input) return "";
			let domain = input.trim();
			// Remove protocol
			domain = domain.replace(/^(https?:\/\/)?(www\.)?/, '');
			// Remove path and query string
			domain = domain.split('/')[0];
			// Remove port if present
			domain = domain.split(':')[0];
			return domain.toLowerCase();
		}

		// Enter key search triggers
		$("#universal-search, #phone, #site").on("keypress", function(e) {
			if (e.which === 13) {
				e.preventDefault();
				let id = $(this).attr('id');
				if (id === 'universal-search') {
					$("#find-universal-button").click();
				} else if (id === 'phone') {
					$("#find-phone-button").click();
				} else if (id === 'site') {
					$("#find-site-button").click();
				}
			}
		});

		// Filter Modal logic
		$('body').on('click', '#filter-button', function() {
			let state = getUrlState();
			let currentAuthorId = state.authorId;
			let currentStatus = state.status;
			
			if ($('#filter-author-select').length) {
				$('#filter-author-select').val(currentAuthorId || '');
			}
			$('#filter-status-select').val(currentStatus || '');
			
			$('#filter-modal').addClass('active');
		});

		$('body').on('click', '#filter-apply', function() {
			let authorId = $('#filter-author-select').length ? $('#filter-author-select').val() : '';
			let status = $('#filter-status-select').val();
			let state = getUrlState();
			loadData({
				search: state.search,
				phone: state.phone,
				universal: state.universal,
				page: 1,
				mode: state.mode,
				sitePage: 1,
				authorId: authorId,
				status: status
			});
			$('#filter-modal').removeClass('active');
		});

		$('body').on('click', '#filter-reset', function() {
			let state = getUrlState();
			loadData({
				search: state.search,
				phone: state.phone,
				universal: state.universal,
				page: 1,
				mode: state.mode,
				sitePage: 1,
				authorId: '',
				status: ''
			});
			$('#filter-modal').removeClass('active');
		});

		$('body').on('click', '[data-filter-modal-close]', function() {
			$('#filter-modal').removeClass('active');
		});

		$('body').on('click', '#filter-modal', function(e) {
			if ($(e.target).hasClass('modal-overlay')) {
				$(this).removeClass('active');
			}
		});
		$('body').on('click', '.pagination li a', function(){
			let params = getUrlState();
			let targetPage = $(this).attr('p');
			if (!targetPage) {
				return;
			}
			loadData({
				search: params.search,
				phone: params.phone,
				universal: params.universal,
				page: parseInt(targetPage, 10),
				mode: params.mode,
				sitePage: params.sitePage,
				highlightId: params.highlightId
			});
		});
		$('body').on('click', '.site-nav', function(){
			let params = getUrlState();
			let targetPage = $(this).data('page');
			if (!targetPage) {
				return;
			}
			loadData({
				search: params.search,
				phone: params.phone,
				universal: params.universal,
				page: 1,
				mode: 'history',
				sitePage: parseInt(targetPage, 10),
				highlightId: params.highlightId
			});
		});
		$('body').on('click', 'table .call', function(){
			let value = $(this).attr('value');
			let params = (new URL(document.location)).searchParams;
			let site = params.get('search');
			let page = params.get('page');
			let mode = params.get('mode') || 'dates';
			let sitePage = params.get('site_page') || '1';
			if (site == null) {
				site = '';
			}
			if (page == null) {
				page = 1;
			}
			$.post(
				'delete_calldate.php',
				{
					id: value
				},
			);

			loadData({
				search: site,
				page: page,
				mode: mode,
				sitePage: sitePage,
				highlightId: getUrlState().highlightId
			});
		});
		$('body').on('click', 'table .comment', function(){
			let row = $(this).closest('tr');
			let comment = row.data('comment') || '';
			let editable = Number(row.data('editable')) === 1;
			let recordId = row.data('id');
			openEditDialog(comment, editable, recordId);
		});
		$(document).on('contextmenu', '#tbody tr', function(event){
			event.preventDefault();
			let row = $(this);
			let phoneValue = row.data('phone') || '';
			let siteValue = row.data('site') || '';
			let commentValue = row.data('comment') || '';
			let callDate = row.data('call-date') || '';

			$('#phone').val(phoneValue).trigger('blur');
			$('#site').val(siteValue);
			$('#comment').val(commentValue);
			$('#datepicker').val(callDate);
			$('#edit_id').val('');
			$('#btn').val('Записать');
			$('#comment').trigger('input');
			return false;
		});
		$('#import-button').on('click', function() {
			$('#import-message').empty();
			$('#importForm')[0].reset();
			$('#import-dialog').dialog('open');
		});
		const editModal = document.getElementById('edit-modal');
		if (editModal) {
			const closeEditModal = () => {
				editModal.classList.remove('active');
				editModal.setAttribute('aria-hidden', 'true');
			};
			const openEditModal = () => {
				editModal.classList.add('active');
				editModal.setAttribute('aria-hidden', 'false');
			};

			window.closeEditModal = closeEditModal;
			window.openEditModal = openEditModal;

			editModal.addEventListener('click', (event) => {
				if (event.target === editModal) {
					closeEditModal();
				}
			});
			editModal.querySelectorAll('[data-modal-close]').forEach((button) => {
				button.addEventListener('click', closeEditModal);
			});
		}

		$('#edit-save-button').on('click', function() {
			sendEditForm();
		});
		$('#import-dialog').dialog({
			autoOpen: false,
			modal: true,
			width: 520,
			buttons: [
				{
					text: 'Импортировать',
					id: 'import-save-button',
					click: function() {
						sendImportForm();
					}
				},
				{
					text: 'Закрыть',
					click: function() {
						$(this).dialog('close');
					}
				}
			]
		});
		$('.mode-button').on('click', function(){
			let mode = $(this).data('mode');
			let state = getControlState();
			updateModeButtons(mode);
			loadData({
				search: $("#site").val(),
				phone: cleanPhone($("#phone").val()),
				page: 1,
				mode: mode,
				sitePage: 1,
				universal: $("#universal-search").val()
			});
		});
		$('body').on('change', '#sort-mode-select', function() {
			let mode = $(this).val();
			let state = getControlState();
			loadData({
				page: 1,
				mode: mode,
				sitePage: 1,
				authorId: getUrlState().authorId
			});
		});

		$('body').on('click', '#find-universal-button', function() {
			let val = $('#universal-search').val();
			let cleanedVal = extractDomain(val); // Clean up URLs to domains
			let state = getControlState();
			loadData({
				universal: cleanedVal,
				page: 1,
				mode: state.mode,
				sitePage: 1,
				authorId: getUrlState().authorId
			});
		});

		$('body').on('keypress', '#universal-search', function(e) {
			if (e.which === 13) {
				$('#find-universal-button').trigger('click');
				return false;
			}
		});
		$('body').on('click', '.row-actions-toggle', function(event) {
			event.stopPropagation();
			let menu = $(this).siblings('.row-actions-menu');
			$('.row-actions-menu').not(menu).removeClass('active');
			menu.toggleClass('active');
			populateAssignmentMenus(menu);
		});
		$('body').on('click', '.row-actions-menu', function(event) {
			event.stopPropagation();
		});
		$('body').on('click', '.row-actions-send', function(event) {
			event.stopPropagation();
			let container = $(this).closest('.row-actions');
			let callId = container.data('call-id');
			let selectedUser = container.find('.row-actions-select').val();
			let status = container.find('.row-actions-status');
			if (!selectedUser) {
				status.text('Выберите пользователя.');
				return;
			}
			status.text('Отправляем...');
			$.post('assign_call.php', { call_id: callId, assigned_to: selectedUser }, function(response) {
				if (response.success) {
					status.text('Передано.');
					refreshNotificationBell();
				} else {
					status.text(response.message || 'Ошибка.');
				}
			}, 'json').fail(function() {
				status.text('Ошибка отправки.');
			});
		});
		$('body').on('click', '.row-actions-copy', function(event) {
			event.stopPropagation();
			let container = $(this).closest('.row-actions');
			let callId = container.data('call-id');
			let link = window.location.origin + '/main.php?highlight_id=' + callId;
			copyToClipboard(link);
			container.find('.row-actions-status').text('Ссылка скопирована.');
		});
		$(document).on('click', function(event) {
			if ($(event.target).closest('.row-actions').length === 0) {
				$('.row-actions-menu').removeClass('active');
			}
		});
		$('body').on('click', '#notification-button', function(event) {
			event.stopPropagation();
			$('#notification-panel').toggleClass('active');
			loadNotifications();
		});
		$('body').on('click', '#notification-panel', function(event) {
			event.stopPropagation();
		});
		$('body').on('click', '#notifications-mark-read', function() {
			$.post('notifications.php', { action: 'mark_read' }, function(response) {
				if (response.success) {
					loadNotifications();
					refreshNotificationBell();
				}
			}, 'json');
		});
		$(document).on('click', function() {
			$('#notification-panel').removeClass('active');
		});

		// New Comment Logic
		const APP_STATUSES = [
			"БАН!", "Продажа!", "Встреча!", "ТКС!", "Отказ!", "Перезвонить!", 
			"Отправлено КП!", "Оставлен телефон, перезвонят!", "Нерабочий!", 
			"Недоступен!", "Ошибочный!", "Не отвечают!", "В отпуске!", 
			"Нет на месте!", "Нет денег!", "Нет времени!", "Нет ума!", 
			"Всё есть!", "Уже звонили!", "Уже работают!", "Работали ранее!", 
			"Только за белые методы!", "Слишком малый бюджет!", "Секретарь!"
		];
		let statusPrefix = "";

		$('#comment').on('focus', function() {
			let val = $(this).val().trim();
			// Only show modal if the field is empty
			if (!val) {
				$('#status-modal').addClass('active');
			}
		});

		$('.status-tag').on('click', function() {
			$(this).toggleClass('selected');
		});

		$('#status-show-more').on('click', function() {
			const secondary = $('#status-tags-secondary');
			const modal = $('#status-modal-inner');
			const btn = $(this);

			secondary.slideDown(200);
			modal.addClass('expanded');
			btn.hide();
		});

		$('#status-done').on('click', function() {
			let selectedStatuses = [];
			$('.status-tag.selected').each(function() {
				selectedStatuses.push($(this).data('status'));
			});
			
			if (selectedStatuses.length > 0) {
				let currentVal = $('#comment').val().trim();
				let newVal = selectedStatuses.join(' ') + (currentVal ? ' ' + currentVal : '');
				$('#comment').val(newVal + ' ');
				statusPrefix = $('#comment').val();
				$('#comment-actions').css('display', 'flex');
			}
			
			// Clear selections
			$('.status-tag').removeClass('selected');
			$('#status-modal').removeClass('active');
			$('#comment').focus();
		});

		$('#status-modal-close').on('click', function() {
			$('#status-modal').removeClass('active');
		});

		$('#comment').on('input', function() {
			let val = $(this).val();
			if (val.length > 0) {
				$('#comment-actions').css('display', 'flex');
			} else {
				$('#comment-actions').hide();
				statusPrefix = "";
				$('#status-modal').addClass('active');
			}
			if (typeof autoGrow === "function") autoGrow(this);
		});

		$("#dynamic-datepicker").datepicker({
			dateFormat: "dd M yy",
			firstDay: 1,
			dayNamesMin: [ "Вс", "Пн", "Вт", "Ср", "Чт", "Пт", "Сб" ],
			monthNames: [ "Январь", "Февраль", "Март", "Апрель", "Май", "Июнь", "Июль","Август", "Сентябрь", "Октябрь", "Ноябрь", "Декабрь" ],
			onSelect: function(dateText) {
				$('#datepicker').val(dateText);
				saveCommentWithFire($('#action-date-trigger'));
			}
		});

		$('#action-date-trigger').on('click', function() {
			$("#dynamic-datepicker").datepicker("show");
		});

		$('#no-reminders-trigger').on('click', function() {
			$('#datepicker').val('');
			saveCommentWithFire($(this));
		});

		$('#status-button-trigger').on('click', function() {
			$('#status-modal').addClass('active');
		});

		function saveCommentWithFire($trigger) {
			// Validation
			let phone = $('#phone').val().trim();
			let site = $('#site').val().trim();
			
			if (!phone || !site) {
				alert('Пожалуйста, введите номер телефона и сайт!');
				return;
			}

			$('#btn').click();
			$('#comment-actions').hide();
			statusPrefix = "";
			
			const anchor = document.getElementById('result_form');
			let rect = anchor ? anchor.getBoundingClientRect() : null;
			let startX = rect ? rect.left + rect.width / 2 : null;
			let startY = rect ? rect.top + rect.height / 2 : null;

			if (!rect || (rect.width === 0 && rect.height === 0)) {
				rect = $trigger[0].getBoundingClientRect();
				startX = rect.left + rect.width / 2;
				startY = rect.top + rect.height / 2;
			}
			
			showFireAnimation(startX, startY);
			
			// Hide "Saved" message after a short delay
			setTimeout(() => {
				$('#result_form').empty();
			}, 2000);
		}

		function showFireAnimation(startX, startY) {
			const overlay = $('#fire-overlay');
			const baseSize = 50;

			const core = $('<img src="fire.webp" class="fire-core">');
			core.css({
				position: 'fixed',
				left: startX + 'px',
				top: startY + 'px',
				width: baseSize + 'px',
				height: baseSize + 'px',
				zIndex: 10000
			});
			overlay.append(core);
			setTimeout(() => core.remove(), 500);
			
			// Generate 8-15 particles
			const particleCount = 8 + Math.floor(Math.random() * 8);
			const baseAngleStep = (Math.PI * 2) / particleCount;
			
			for (let i = 0; i < particleCount; i++) {
				const delay = i * (50 + Math.random() * 50); // 50-100ms stagger
				const duration = 800 + Math.random() * 400; // 0.8-1.2s
				const sizeMultiplier = 0.3 + Math.random() * 1.2; // 30%-150%
				const size = baseSize * sizeMultiplier;
				const scaleIncrease = 1.2 + Math.random() * 0.2; // 20-40% growth
				const rotation = (5 + Math.random() * 10) * (Math.random() > 0.5 ? 1 : -1); // 5-15 deg
				const distance = 80 + Math.random() * 120;
				
				// Radial spread with slight curve variation
				const angle = (baseAngleStep * i) + (Math.random() * 0.4 - 0.2);
				const curveOffset = (Math.random() * 30 - 15); // Slight curve
				const midDistance = distance * (0.55 + Math.random() * 0.15);
				const curveOffsetY = (Math.random() * 20 - 10);
				
				setTimeout(() => {
					const fire = $('<img src="fire.webp" class="fire-particle">');
					
					fire.css({
						position: 'fixed',
						left: startX + 'px',
						top: startY + 'px',
						width: size + 'px',
						height: size + 'px',
						zIndex: 10000,
						'--tx2': (Math.cos(angle) * midDistance + curveOffset) + 'px',
						'--ty2': (Math.sin(angle) * midDistance + curveOffsetY) + 'px',
						'--tx': (Math.cos(angle) * distance + curveOffset) + 'px',
						'--ty': (Math.sin(angle) * distance + curveOffsetY) + 'px',
						'--tr': rotation + 'deg',
						'--scale-end': scaleIncrease,
						'--duration': duration + 'ms'
					});
					
					overlay.append(fire);
					setTimeout(() => fire.remove(), duration + 100);
				}, delay);
			}
		}

		$(document).on('click', function(e) {
			if ($(e.target).hasClass('modal-overlay')) {
				$(e.target).removeClass('active');
			}
		});
	});

	function loadData(options) {
		let query = new URLSearchParams();
		let search = options.search || '';
		let phone = options.phone || '';
		let page = options.page || 1;
		let mode = options.mode || 'dates';
		let sitePage = options.sitePage || 1;
		let highlightId = options.highlightId || '';
		let universal = options.universal || '';
		let authorId = options.authorId || '';
		let status = options.status || '';
		
		if (search) {
			query.set('search', search);
		}
		if (phone) {
			query.set('phone', phone);
		}
		if (universal) {
			query.set('universal', universal);
		}
		if (authorId) {
			query.set('author_id', authorId);
		}
		if (status) {
			query.set('status', status);
		}
		if (page > 1) {
			query.set('page', page);
		}
		query.set('mode', mode);
		if (sitePage > 1) {
			query.set('site_page', sitePage);
		}
		if (highlightId) {
			query.set('highlight_id', highlightId);
		}

		let url = "/main.php";
		if (query.toString()) {
			url += "?" + query.toString();
		}

		window.history.pushState({}, document.title, url);

		$.get(
			"show_base.php",
			{
				search: search,
				phone: phone,
				universal: universal,
				page: page,
				mode: mode,
				site_page: sitePage,
				highlight_id: highlightId,
				author_id: authorId,
				status: status
			},
			onAjaxSuccess
		);

		function onAjaxSuccess(data) {
			$('#data').html(data);
			
			// Update "Сегодня" in header
			let todayCount = $('#data').find('.user-today-value').first().text();
			if (todayCount !== "") {
				$('#header-today-count').text(todayCount);
			}

			resetEditState();
			populateAssignmentMenus();
			scrollToHighlight();
		}
	};

	function cleanPhone(phone) {
		return phone.replace(/[^\d+]/g, '');
	}

	function resetEditState() {
		document.getElementById("comment").value = "";
		$("#edit_id").val("");
		$("#btn").val("Записать");
	}

	function updateModeButtons(mode) {
		$('.mode-button').removeClass('active');
		$('.mode-button[data-mode="' + mode + '"]').addClass('active');
	}

	function getControlState() {
		return {
			mode: $('#sort-mode-select').val() || 'dates'
		};
	}

	function getUrlState() {
		let params = (new URL(document.location)).searchParams;
		return {
			search: params.get('search') || '',
			phone: params.get('phone') || '',
			universal: params.get('universal') || '',
			page: parseInt(params.get('page') || '1', 10),
			mode: params.get('mode') || 'dates',
			sitePage: parseInt(params.get('site_page') || '1', 10),
			highlightId: params.get('highlight_id') || '',
			authorId: params.get('author_id') || '',
			status: params.get('status') || ''
		};
	}

	function populateAssignmentMenus(container) {
		let $menus = container ? $(container).find('.row-actions-select') : $('.row-actions-select');
		$menus.each(function() {
			let $select = $(this);
			if ($select.data('populated')) {
				return;
			}
			$select.append($('<option>', { value: '', text: 'Выберите пользователя' }));
			(window.availableUsers || []).forEach(function(user) {
				if (user.userid === window.currentUserId) {
					return;
				}
				$select.append($('<option>', { value: user.userid, text: user.userlogin }));
			});
			$select.data('populated', true);
		});
	}

	function copyToClipboard(text) {
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(text);
			return;
		}
		let temp = document.createElement('textarea');
		temp.value = text;
		document.body.appendChild(temp);
		temp.select();
		document.execCommand('copy');
		document.body.removeChild(temp);
	}

	function scrollToHighlight() {
		let params = new URLSearchParams(window.location.search);
		let highlightId = params.get('highlight_id');
		if (!highlightId) {
			return;
		}
		let target = document.getElementById('call-row-' + highlightId);
		if (target) {
			target.classList.add('highlighted-row');
			target.scrollIntoView({ behavior: 'smooth', block: 'center' });
		}
	}

	function refreshNotificationBell() {
		$.get('notifications.php', function(response) {
			if (response && typeof response.unread_count !== 'undefined') {
				let hasUnread = response.unread_count > 0;
				$('#notification-dot').toggleClass('active', hasUnread);
			}
		}, 'json');
	}

	function loadNotifications() {
		$.get('notifications.php', function(response) {
			if (!response || !response.notifications) {
				return;
			}
			let list = $('#notification-list');
			list.empty();
			if (response.notifications.length === 0) {
				list.append('<div class="notification-empty">Нет новых уведомлений.</div>');
			} else {
				response.notifications.forEach(function(item) {
					let callDate = item.nextcalldate ? item.nextcalldate : 'Без даты';
					let assignedAt = item.assigned_at || '';
					let from = item.assigned_by || 'Неизвестно';
					let unreadClass = item.read_at ? '' : 'unread';
					let link = '/main.php?highlight_id=' + item.call_id;
					let html = '<a class="notification-item ' + unreadClass + '" href="' + link + '">' +
						'<div class="notification-title">Назначен звонок - ' + callDate + '</div>' +
						'<div class="notification-meta">' + assignedAt + ' • от: ' + from + '</div>' +
						'</a>';
					list.append(html);
				});
			}
			let hasUnread = response.unread_count > 0;
			$('#notification-dot').toggleClass('active', hasUnread);
		}, 'json');
	}
 
	function sendAjaxForm(ajax_form, url, site, page) {
    $("#btn").prop("disabled", true).val("Ждите...");

    let formData = $("#" + ajax_form).serializeArray();
    // Clean phone in form data
    for (let i = 0; i < formData.length; i++) {
        if (formData[i].name === 'phone') {
            formData[i].value = cleanPhone(formData[i].value);
        }
    }

    $.ajax({
        url: url,
        type: "POST",
        dataType: "json",
        data: formData,
        success: function(response) {
            $("#btn").prop("disabled", false).val("Записать");
            var result = response;

            if (result.success) {
                let params = getUrlState();
				let searchVal = $("#site").val();
				let phoneVal = cleanPhone($("#phone").val());
				loadData({
					search: searchVal,
					phone: phoneVal,
					page: params.page,
					mode: params.mode,
					sitePage: params.sitePage
				});
                
                $('#sendForm')[0].reset();
				resetEditState();
                
                $('#result_form').html('<span style="color:red;">' + result.message + '</span>');
                setTimeout(function() { $('#result_form').empty(); }, 3000);
            } else {
                alert("Ошибка: " + result.message);
            }
        },
        error: function(xhr, status, error) {
            $("#btn").prop("disabled", false).val("Записать");
            console.error("Ошибка сервера:", xhr.responseText);
            alert("Не удалось сохранить данные. Проверьте консоль (F12).");
        }
    });
}

	function openEditDialog(comment, editable, recordId) {
		$('#edit-comment').val(comment);
		$('#edit_id_dialog').val(recordId || '');
		$('#edit-message').empty();

		if (!editable) {
			$('#edit-message').html('<span style="color:#dc3545;">Комментарий можно редактировать только в течение 1 часа после добавления.</span>');
			$('#edit-comment').prop('disabled', true);
			$('#edit-save-button').prop('disabled', true);
		} else {
			$('#edit-comment').prop('disabled', false);
			$('#edit-save-button').prop('disabled', false);
		}

		if (typeof window.openEditModal === 'function') {
			window.openEditModal();
		}
	}

	function sendEditForm() {
		if (!$('#edit_id_dialog').val()) {
			$('#edit-message').html('<span style="color:#dc3545;">Не удалось определить запись для редактирования.</span>');
			return;
		}

		$('#edit-save-button').prop('disabled', true);
		$.ajax({
			url: 'send_query.php',
			type: 'POST',
			dataType: 'json',
			data: $('#editForm').serialize(),
			success: function(response) {
				if (response.success) {
					let params = getUrlState();
					loadData({
						search: params.search,
						phone: params.phone,
						page: params.page,
						mode: params.mode,
						sitePage: params.sitePage
					});
					if (typeof window.closeEditModal === 'function') {
						window.closeEditModal();
					}
				} else {
					$('#edit-message').html('<span style="color:#dc3545;">' + response.message + '</span>');
				}
			},
			error: function() {
				$('#edit-message').html('<span style="color:#dc3545;">Не удалось сохранить комментарий.</span>');
			},
			complete: function() {
				$('#edit-save-button').prop('disabled', false);
			}
		});
	}

	function sendImportForm() {
		let fileInput = $('#import_file')[0];
		if (!fileInput || !fileInput.files || !fileInput.files.length) {
			$('#import-message').html('<span style="color:#dc3545;">Выберите файл для импорта.</span>');
			return;
		}

		$('#import-save-button').prop('disabled', true);
		let formData = new FormData();
		formData.append('import_file', fileInput.files[0]);

		$.ajax({
			url: 'import.php',
			type: 'POST',
			dataType: 'json',
			data: formData,
			contentType: false,
			processData: false,
			success: function(response) {
				if (response.success) {
					let params = getUrlState();
					loadData({
						search: params.search,
						phone: params.phone,
						page: params.page,
						mode: params.mode,
						sitePage: params.sitePage
					});
					$('#import-message').html('<span style="color:green;">' + response.message + '</span>');
				} else {
					$('#import-message').html('<span style="color:#dc3545;">' + response.message + '</span>');
				}
			},
			error: function() {
				$('#import-message').html('<span style="color:#dc3545;">Не удалось выполнить импорт.</span>');
			},
			complete: function() {
				$('#import-save-button').prop('disabled', false);
			}
		});
	}
	</script>

<div class="container">
	<div class="header-container">
		<div class="header-top-tier" style="display: flex; gap: 20px; align-items: center; justify-content: space-between;">
			<div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
				<a href="/main.php" class="home-button">На главную</a>
				<button type="button" id="filter-button" class="mode-button">Фильтр</button>
				<div class="universal-search-wrapper" style="display: flex; gap: 5px; align-items: center;">
					<input type="text" id="universal-search" placeholder="Общий поиск..." style="padding: 8px 12px; border: 1px solid var(--line); border-radius: 8px; width: 200px;">
					<button type="button" id="find-universal-button" class="find-button" title="Искать везде" style=" background-image: url('/images/find-icon.svg'); background-color: #fff; background-size: 20px; background-position: center; background-repeat: no-repeat; padding: 0px; width: 34px; height: 32px; border: 1px solid var(--line); border-radius: 8px;"></button>
				</div>
			</div>

			<div style="display: flex; gap: 20px; align-items: center;">
				<div class="current-user">
					<span class="current-user-role"><?php echo htmlspecialchars($currentUser['userlogin']); ?> - <?php echo htmlspecialchars($currentUserRoleLabel); ?></span>
					<span class="header-stat current-user-role" style="margin-left: 10px; font-weight: 600;">Сегодня: <span id="header-today-count"><?php echo $userTodaySavesInitial; ?></span></span>
				</div>
				<div class="top-actions-right">
					<div class="notification-wrapper">
						<button type="button" id="notification-button" class="notification-button" title="Уведомления">
							<span class="notification-icon">🔔</span>
							<span id="notification-dot" class="notification-dot"></span>
						</button>
						<div id="notification-panel" class="notification-panel">
							<div class="notification-header">
								<span>Уведомления</span>
								<button type="button" id="notifications-mark-read" class="notification-mark-read">Отметить прочитанными</button>
							</div>
							<div id="notification-list" class="notification-list"></div>
						</div>
					</div>
					<?php if ($isAdmin) { ?>
						<a href="/managment.php" class="home-button">Управление пользователями</a>
					<?php } ?>
					<div style="display: flex; flex-direction: column; gap: 10px; align-items: center;">
						<button type="button" class="import-button" id="import-button">Импорт</button>
						<form class="exit" method="POST" action="logout.php">
							<input name="submit" type="submit" value="Выйти">
						</form>
					</div>
				</div>
			</div>
		</div>
	</div>
	<div class="header-bottom-tier" style="position: sticky; top: 12px; z-index: 50; background: var(--bg); display: flex; flex-direction: column; gap: 12px; border-radius: 12px;">
		<div class="forms">
			<form method="post" id="sendForm" action="">
				<!-- Верхний ряд: Поля ввода -->
				<div class="row first-row">
					<div class="input-column">
						<div class="find-row">
							<input name="phone" placeholder="Телефон: +7 (234) 567-89-00" id="phone" type="tel">
							<input class="find-button" type="submit" value="" id="find-phone-button" title="Найти по телефону" style="border: none;">
						</div>
					</div>
					<div class="input-column">
						<div class="find-row">
							<input name="site" placeholder="Сайт: example.ru" type="text" id="site">
							<input class="find-button" type="submit" value="" id="find-site-button" title="Найти по сайту" style="border: none;">
						</div>
					</div>
					<div class="input-column">
						<input type="hidden" id="datepicker" name="date">
					</div>
					<div class="input-column save-button" style="display: none;">
						<input type="submit" value="Записать" id="btn">
					</div>
				</div>
				
				<!-- Нижний ряд: Комментарий -->
				<div class="row">
					<div class="input-column" style="width: 100%; position: relative;">
						<textarea rows="3" cols="100" name="comment" id="comment" style="min-height: 100px; padding-right: 220px;" placeholder="Выберите статус/тег звонка, затем напишите Ваш комментарий и поставьте дату следующего звонка"></textarea>
						<div id="comment-actions" style="display: none; position: absolute; right: 20px; top: 10px; flex-direction: column; gap: 8px; align-items: flex-end; z-index: 5;">
							<div style="display: flex; align-items: center; gap: 8px; cursor: pointer;" id="action-date-trigger">
								<span style="font-size: 14px; color: var(--text);">Дата следующего звонка</span>
								<img src="/images/ui-icons_444444_256x240.png" style="width: 20px; height: 20px; object-fit: none; object-position: -96px -112px;" alt="calendar">
							</div>
							<div style="display: flex; align-items: center; gap: 8px; cursor: pointer;" id="status-button-trigger">
								<span style="font-size: 14px; color: var(--text);">Статус</span>
								<span style="font-size: 18px;">🏷️</span>
							</div>
							<div style="display: flex; align-items: center; gap: 8px; cursor: pointer;" id="no-reminders-trigger">
								<span style="font-size: 14px; color: var(--text);">Не напоминать</span>
								<img src="/images/ui-icons_444444_256x240.png" style="width: 20px; height: 20px; object-fit: none; object-position: -80px -160px;" alt="mute">
							</div>
							<input type="text" id="dynamic-datepicker" style="position: absolute; visibility: hidden; width: 0; height: 0;">
						</div>
					</div>
				</div>
				<input type="hidden" name="edit_id" id="edit_id">
			</form>
			<div id="result_form" style="display: flex; justify-content: center; align-items: center;"></div>
		</div>
	</div>
	<div id="status-modal" class="modal-overlay" aria-hidden="true">
		<div class="modal-content status-modal-content" id="status-modal-inner">
			<div class="modal-header">
				<h2 class="modal-title">Выберите статус/тег</h2>
				<button type="button" class="modal-close" id="status-modal-close">&times;</button>
			</div>
			<div class="status-tags-container">
				<!-- Primary statuses (always visible) -->
				<div class="status-tags-primary" id="status-tags-primary">
					<button type="button" class="status-tag" data-status="БАН!">БАН!</button>
					<button type="button" class="status-tag" data-status="Продажа!">Продажа!</button>
					<button type="button" class="status-tag" data-status="Встреча!">Встреча!</button>
					<button type="button" class="status-tag" data-status="ТКС!">ТКС!</button>
					<button type="button" class="status-tag" data-status="Отказ!">Отказ!</button>
					<button type="button" class="status-tag" data-status="Перезвонить!">Перезвонить!</button>
					<button type="button" class="status-tag" data-status="Отправлено КП!">Отправлено КП!</button>
					<button type="button" class="status-tag" data-status="Недоступен!">Недоступен!</button>
					<button type="button" class="status-tag" data-status="В отпуске!">В отпуске!</button>
					<button type="button" class="status-tag" data-status="Нет времени!">Нет времени!</button>
				</div>
				
				<!-- Show more toggle -->
				<button type="button" class="status-show-more" id="status-show-more">
					<span>Показать больше</span>
					<span class="status-show-more-icon">▼</span>
				</button>
				
				<!-- Secondary statuses (hidden by default) -->
				<div class="status-tags-secondary" id="status-tags-secondary" style="display: none;">
					<button type="button" class="status-tag" data-status="Оставлен телефон, перезвонят!">Оставлен телефон!</button>
					<button type="button" class="status-tag" data-status="Нерабочий!">Нерабочий!</button>
					<button type="button" class="status-tag" data-status="Ошибочный!">Ошибочный!</button>
					<button type="button" class="status-tag" data-status="Не отвечают!">Не отвечают!</button>
					<button type="button" class="status-tag" data-status="Нет на месте!">Нет на месте!</button>
					<button type="button" class="status-tag" data-status="Нет денег!">Нет денег!</button>
					<button type="button" class="status-tag" data-status="Нет ума!">Нет ума!</button>
					<button type="button" class="status-tag" data-status="Всё есть!">Всё есть!</button>
					<button type="button" class="status-tag" data-status="Уже звонили!">Уже звонили!</button>
					<button type="button" class="status-tag" data-status="Уже работают!">Уже работают!</button>
					<button type="button" class="status-tag" data-status="Работали ранее!">Работали ранее!</button>
					<button type="button" class="status-tag" data-status="Только за белые методы!">Только белые методы!</button>
					<button type="button" class="status-tag" data-status="Слишком малый бюджет!">Малый бюджет!</button>
					<button type="button" class="status-tag" data-status="Секретарь!">Секретарь!</button>
				</div>
			</div>
			<div style="text-align: center; margin-top: 15px;">
				<button type="button" class="btn-primary" id="status-done" style="padding: 8px 30px; border-radius: 8px; border: none; background: var(--accent-strong); color: white; cursor: pointer;">Готово</button>
			</div>
		</div>
	</div>
			</div>
		</div>
	</div>
	<div id="fire-overlay" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; pointer-events: none; z-index: 9999; overflow: hidden;"></div>
	<div id="filter-modal" class="modal-overlay" aria-hidden="true">
		<div class="modal-content filter-modal-content">
			<div class="modal-header">
				<h2 class="modal-title"><?php echo $isAdmin ? 'Фильтры' : 'Фильтр'; ?></h2>
				<button type="button" class="modal-close" data-filter-modal-close>&times;</button>
			</div>
			
			<div style="margin: 20px 0;">
				<div style="margin-bottom: 15px;">
					<label style="display: block; margin-bottom: 8px; font-weight: 600;">Режим отображения:</label>
					<select id="sort-mode-select" style="width: 100%; padding: 10px; border: 1px solid var(--line); border-radius: 8px; background: var(--surface);">
						<option value="dates" <?php echo ($mode === 'dates' ? 'selected' : ''); ?>>По датам</option>
						<option value="history" <?php echo ($mode === 'history' ? 'selected' : ''); ?>>История комментариев</option>
					</select>
				</div>
				
				<div style="margin-bottom: 15px;">
					<label style="display: block; margin-bottom: 8px; font-weight: 600;">По статусу:</label>
					<select id="filter-status-select" style="width: 100%; padding: 10px; border: 1px solid var(--line); border-radius: 8px; background: var(--surface);">
						<option value="">Все статусы</option>
						<option value="БАН!">БАН!</option>
						<option value="Продажа!">Продажа!</option>
						<option value="Встреча!">Встреча!</option>
						<option value="ТКС!">ТКС!</option>
						<option value="Отказ!">Отказ!</option>
						<option value="Перезвонить!">Перезвонить!</option>
						<option value="Отправлено КП!">Отправлено КП!</option>
						<option value="Оставлен телефон, перезвонят!">Оставлен телефон!</option>
						<option value="Нерабочий!">Нерабочий!</option>
						<option value="Недоступен!">Недоступен!</option>
						<option value="Ошибочный!">Ошибочный!</option>
						<option value="Не отвечают!">Не отвечают!</option>
						<option value="В отпуске!">В отпуске!</option>
						<option value="Нет на месте!">Нет на месте!</option>
						<option value="Нет денег!">Нет денег!</option>
						<option value="Нет времени!">Нет времени!</option>
						<option value="Нет ума!">Нет ума!</option>
						<option value="Всё есть!">Всё есть!</option>
						<option value="Уже звонили!">Уже звонили!</option>
						<option value="Уже работают!">Уже работают!</option>
						<option value="Работали ранее!">Работали ранее!</option>
						<option value="Только за белые методы!">Только белые методы!</option>
						<option value="Слишком малый бюджет!">Малый бюджет!</option>
						<option value="Секретарь!">Секретарь!</option>
					</select>
				</div>

				<?php if ($isAdmin): ?>
				<div style="margin-bottom: 15px;">
					<label style="display: block; margin-bottom: 8px; font-weight: 600;">По автору:</label>
					<select id="filter-author-select" style="width: 100%; padding: 10px; border: 1px solid var(--line); border-radius: 8px; background: var(--surface);">
						<option value="">Все пользователи</option>
						<?php foreach ($userList as $user): ?>
							<option value="<?php echo $user['userid']; ?>"><?php echo htmlspecialchars($user['userlogin']); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<?php endif; ?>
			</div>
			
			<div class="modal-actions" style="margin-top: 25px;">
				<button type="button" class="modal-secondary" id="filter-reset">Сбросить</button>
				<button type="button" class="btn-primary" id="filter-apply" style="padding: 10px 20px; border-radius: 8px; border: none; background: var(--accent-strong); color: white; cursor: pointer;">Применить</button>
			</div>
		</div>
	</div>
	<div id="edit-modal" class="modal-overlay" aria-hidden="true">
		<div class="modal-content" role="dialog" aria-modal="true" aria-labelledby="edit-modal-title">
			<div class="modal-header">
				<div class="modal-title" id="edit-modal-title">Редактирование комментария</div>
				<button type="button" class="modal-close" data-modal-close aria-label="Закрыть">×</button>
			</div>
			<div class="dialog-message" id="edit-message"></div>
			<form id="editForm">
				<textarea rows="4" cols="100" name="comment" id="edit-comment" placeholder="Введите новый текст комментария..."></textarea>
				<input type="hidden" name="edit_id" id="edit_id_dialog">
			</form>
			<div class="modal-actions">
				<button type="button" class="modal-secondary" data-modal-close>Закрыть</button>
				<button type="button" class="modal-primary" id="edit-save-button">Сохранить</button>
			</div>
		</div>
	</div>

	<div id="import-dialog" title="Импорт данных" style="display:none;">
		<div class="dialog-message">Формат: телефон; сайт; дата (дд.мм.гггг); комментарий.</div>
		<form id="importForm" enctype="multipart/form-data">
			<input type="file" name="import_file" id="import_file" accept=".txt,.csv">
		</form>
		<div class="import-examples">
			<div>Примеры файлов для импорта:</div>
			<ul>
				<li><a href="/import_example.csv" download>import_example.csv</a></li>
				<li><a href="/import_example.txt" download>import_example.txt</a></li>
			</ul>
		</div>
		<div class="dialog-message" id="import-message"></div>
	</div>


	<div id="data">
		<?php include 'show_base.php';?>
	</div>

</body>
</html>

/**
 * Stock - family inventory (shoes, bikes, skis, ski boots and more).
 * Vanilla JS, no build step. Strings go through Nextcloud's t() so they are
 * translated with the files in l10n/.
 */
(function () {
	'use strict'

	const APP = 'famstock'
	// Text is always inserted with textContent, so Nextcloud's HTML escaping is not needed.
	const t = (text, vars) => (window.t
		? window.t(APP, text, vars, undefined, { escape: false })
		: text.replace(/{(\w+)}/g, (m, k) => (vars && k in vars ? vars[k] : m)))

	let STATES = []
	let stateById = {}
	function initStates() {
		STATES = [
			{ id: 'new', label: t('New') },
			{ id: 'good', label: t('Good') },
			{ id: 'used', label: t('Used') },
			{ id: 'worn', label: t('Worn out') },
			{ id: 'to_give', label: t('To give away / sell') },
		]
		stateById = Object.fromEntries(STATES.map(s => [s.id, s]))
	}

	const state = {
		items: [],
		categories: [],
		category: '',
		search: '',
		owner: '',
		itemState: '',
		loan: '', // '', 'lent', 'borrowed', 'overdue', 'returned'
		choices: {}, // choice field key => wanted option (fields of the selected category)
		view: 'cards', // 'cards' | 'list', remembered on this device
		sort: 'name',
		sortDesc: false,
	}

	const PREFS_KEY = 'famstock.view'
	function loadPrefs() {
		try {
			const prefs = JSON.parse(window.localStorage.getItem(PREFS_KEY) || '{}')
			if (prefs.view === 'list' || prefs.view === 'cards') state.view = prefs.view
			if (SORTS().some(o => o.id === prefs.sort)) state.sort = prefs.sort
			state.sortDesc = prefs.sortDesc === true
		} catch (e) { /* private mode or broken value */ }
	}
	function savePrefs() {
		try {
			window.localStorage.setItem(PREFS_KEY, JSON.stringify({ view: state.view, sort: state.sort, sortDesc: state.sortDesc }))
		} catch (e) { /* ignore */ }
	}

	const SORTS = () => [
		{ id: 'name', label: t('Name') },
		{ id: 'owner', label: t('Owner') },
		{ id: 'size', label: t('Size') },
		{ id: 'category', label: t('Category') },
		{ id: 'location', label: t('Location') },
		{ id: 'state', label: t('Condition') },
		{ id: 'purchaseDate', label: t('Purchase date') },
		{ id: 'price', label: t('Price') },
		{ id: 'updatedAt', label: t('Last modified') },
	]

	const FIELD_TYPES = () => [
		{ id: 'text', label: t('Text') },
		{ id: 'number', label: t('Number') },
		{ id: 'date', label: t('Date') },
		{ id: 'bool', label: t('Yes / no') },
		{ id: 'choice', label: t('List of choices') },
	]

	/** "Sport, City" or one per line -> ['Sport', 'City'] */
	const splitOptions = text => String(text || '').split(/[,\n]/).map(o => o.trim()).filter(Boolean)

	let root, apiBase, categoriesUrl, itemUrlTemplate, adminUrl

	// ---------- helpers ----------

	function el(tag, attrs, ...children) {
		const node = document.createElement(tag)
		for (const [key, value] of Object.entries(attrs || {})) {
			if (value === null || value === undefined || value === false) continue
			if (key === 'class') node.className = value
			else if (key.startsWith('on')) node.addEventListener(key.slice(2), value)
			else if (key === 'dataset') Object.assign(node.dataset, value)
			else if (value === true) node.setAttribute(key, '')
			else node.setAttribute(key, value)
		}
		for (const child of children.flat()) {
			if (child === null || child === undefined || child === false) continue
			node.append(child instanceof Node ? child : document.createTextNode(String(child)))
		}
		return node
	}

	function requestToken() {
		return (window.OC && window.OC.requestToken) || document.head.dataset.requesttoken || ''
	}

	async function request(url, options = {}) {
		const headers = Object.assign({ requesttoken: requestToken(), Accept: 'application/json' }, options.headers || {})
		const init = Object.assign({}, options, { headers, credentials: 'same-origin' })
		if (options.json !== undefined) {
			init.body = JSON.stringify(options.json)
			headers['Content-Type'] = 'application/json'
			delete init.json
		}
		const res = await fetch(url, init)
		let data = null
		try { data = await res.json() } catch (e) { /* empty body */ }
		if (!res.ok) {
			const err = new Error((data && data.message) || t('Error {code}', { code: res.status }))
			err.status = res.status
			err.errors = (data && data.errors) || {}
			err.current = data && data.current
			throw err
		}
		return data
	}

	const api = (path, options) => request(apiBase + path, options)

	function photoUrl(item, size) {
		return apiBase + '/' + item.id + '/photo?size=' + size + '&v=' + item.revision
	}

	function itemUrl(item) {
		return itemUrlTemplate.replace('{id}', item.id)
	}

	function toast(message, isError) {
		const node = el('div', { class: 'famstock-toast' + (isError ? ' error' : ''), role: 'status' }, message)
		document.body.append(node)
		setTimeout(() => node.classList.add('visible'), 10)
		setTimeout(() => { node.classList.remove('visible'); setTimeout(() => node.remove(), 300) }, 4000)
	}

	function uniqueValues(field) {
		return [...new Set(state.items.map(i => i[field]).filter(Boolean))].sort((a, b) => a.localeCompare(b))
	}

	function today() {
		const d = new Date()
		return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10)
	}

	function formatDate(iso) {
		if (!iso) return ''
		const d = new Date(iso + 'T00:00:00')
		if (isNaN(d)) return iso
		try {
			return d.toLocaleDateString(locale())
		} catch (e) {
			return d.toLocaleDateString()
		}
	}

	/** Nextcloud locale (e.g. "fr_FR" -> "fr-FR"), not the browser's. */
	function locale() {
		const value = (window.OC && OC.getLocale && OC.getLocale()) || document.documentElement.lang || ''
		return value ? value.replace('_', '-') : undefined
	}

	/** Loan in progress, if any (loans are stored oldest first). */
	function activeLoan(item) {
		return [...(item.loans || [])].reverse().find(l => !l.returned) || null
	}

	/** A borrowed object that was given back: no longer in the house. */
	function isGivenBack(item) {
		const loans = item.loans || []
		const last = loans[loans.length - 1]
		return !!last && last.direction === 'borrowed' && !!last.returned
	}

	function isOverdue(loan) {
		return !!loan && !loan.returned && !!loan.due && loan.due < today()
	}

	function newId() {
		return (window.crypto && crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random().toString(16).slice(2)).replace(/[^A-Za-z0-9_-]/g, '').slice(0, 40)
	}

	function uniquePeople() {
		const names = state.items.flatMap(i => (i.loans || []).map(l => l.person)).filter(Boolean)
		return [...new Set(names)].sort((a, b) => a.localeCompare(b))
	}

	function categoryOf(item) {
		return state.categories.find(c => c.key === item.category) || { key: item.category, name: item.category, icon: '📦', sizeLabel: t('Size'), sizeHint: '' }
	}

	/** Downscale a picture in the browser before upload (phones produce 5-10 MB photos). */
	async function shrinkImage(file, max = 2000) {
		if (!window.createImageBitmap || !file.type.startsWith('image/')) return file
		try {
			const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' })
			const ratio = Math.min(1, max / Math.max(bitmap.width, bitmap.height))
			const canvas = document.createElement('canvas')
			canvas.width = Math.round(bitmap.width * ratio)
			canvas.height = Math.round(bitmap.height * ratio)
			const ctx = canvas.getContext('2d')
			ctx.fillStyle = '#fff'
			ctx.fillRect(0, 0, canvas.width, canvas.height)
			ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
			const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.88))
			return blob || file
		} catch (e) {
			return file
		}
	}

	function qrSvg(text) {
		const factory = window.famstockQrcode || window.qrcode
		if (!factory) return null
		const qr = factory(0, 'M')
		qr.addData(text)
		qr.make()
		const holder = document.createElement('div')
		holder.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true })
		return holder.firstElementChild
	}

	// ---------- data ----------

	async function load() {
		const [categories, items] = await Promise.all([request(categoriesUrl), api('')])
		state.categories = categories
		state.items = items
		if (state.category && !state.categories.some(c => c.key === state.category)) {
			state.category = ''
			state.choices = {}
		}
		render()
	}

	function filteredItems() {
		const q = state.search.trim().toLowerCase()
		return state.items.filter(item => {
			if (state.category && item.category !== state.category) return false
			if (state.owner && item.owner !== state.owner) return false
			if (state.itemState && item.state !== state.itemState) return false
			const loan = activeLoan(item)
			if (state.loan === 'returned') {
				if (!isGivenBack(item)) return false
			} else {
				if (isGivenBack(item)) return false
				if (state.loan === 'lent' && !(loan && loan.direction === 'lent')) return false
				if (state.loan === 'borrowed' && !(loan && loan.direction === 'borrowed')) return false
				if (state.loan === 'overdue' && !isOverdue(loan)) return false
			}
			for (const [key, wanted] of Object.entries(state.choices)) {
				if (wanted && (item.extra || {})[key] !== wanted) return false
			}
			if (q) {
				const hay = [item.name, item.brand, item.owner, item.size, item.location, item.notes,
					...Object.values(item.extra || {}), ...(item.loans || []).map(l => l.person)].join(' ').toLowerCase()
				if (!hay.includes(q)) return false
			}
			return true
		}).sort(compareItems)
	}

	const collator = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' })
	const STATE_ORDER = ['new', 'good', 'used', 'worn', 'to_give']

	/** Sorts on the chosen column; empty values always last, then by name. */
	function compareItems(a, b) {
		const value = item => {
			switch (state.sort) {
				case 'category': {
					const index = state.categories.findIndex(c => c.key === item.category)
					return index < 0 ? state.categories.length : index
				}
				case 'state': return STATE_ORDER.indexOf(item.state)
				case 'price': return item.price ?? null
				case 'updatedAt': return item.updatedAt || 0
				default: return item[state.sort] || null
			}
		}
		const va = value(a)
		const vb = value(b)
		let result = 0
		if (va === null || vb === null) {
			if (va !== vb) return va === null ? 1 : -1
		} else {
			result = typeof va === 'number' && typeof vb === 'number' ? va - vb : collator.compare(String(va), String(vb))
		}
		if (state.sortDesc) result = -result
		return result || collator.compare(a.name, b.name) || a.id - b.id
	}

	function replaceItem(saved) {
		const idx = state.items.findIndex(i => i.id === saved.id)
		if (idx >= 0) state.items[idx] = saved
		else state.items.push(saved)
	}

	// ---------- rendering ----------

	function render() {
		const items = filteredItems()
		const countFor = key => state.items.filter(i => !isGivenBack(i) && (!key || i.category === key)).length

		const tabs = el('nav', { class: 'famstock-tabs', 'aria-label': t('Categories') },
			[{ key: '', name: t('All'), icon: '📦' }, ...state.categories].map(c =>
				el('button', {
					class: 'famstock-tab' + (state.category === c.key ? ' active' : ''),
					type: 'button',
					'aria-pressed': state.category === c.key ? 'true' : 'false',
					onclick: () => { state.category = c.key; state.choices = {}; render() },
				}, c.icon ? el('span', { class: 'icon', 'aria-hidden': 'true' }, c.icon) : null, ' ', c.name,
				el('span', { class: 'count' }, countFor(c.key))),
			),
			el('button', { class: 'famstock-tab famstock-tab-add', type: 'button', title: t('New category'), 'aria-label': t('New category'), onclick: () => openCategoryDialog() }, '+'),
			adminUrl ? el('a', { class: 'famstock-tab famstock-tab-admin button', href: adminUrl, title: t('Manage categories') }, '⚙️') : null,
		)

		const searchInput = el('input', {
			type: 'search', placeholder: t('Search…'), value: state.search, 'aria-label': t('Search'),
			oninput: e => { state.search = e.target.value; renderGrid() },
		})
		const ownerSelect = el('select', { 'aria-label': t('Owner'), onchange: e => { state.owner = e.target.value; renderGrid() } },
			el('option', { value: '' }, t('Everyone')),
			uniqueValues('owner').map(o => el('option', { value: o, selected: state.owner === o }, o)),
		)
		const stateSelect = el('select', { 'aria-label': t('Condition'), onchange: e => { state.itemState = e.target.value; renderGrid() } },
			el('option', { value: '' }, t('Any condition')),
			STATES.map(s => el('option', { value: s.id, selected: state.itemState === s.id }, s.label)),
		)

		const overdueCount = state.items.filter(i => isOverdue(activeLoan(i))).length
		const loanSelect = el('select', { 'aria-label': t('Loans'), onchange: e => { state.loan = e.target.value; renderGrid() } },
			[
				{ id: '', label: t('All items') },
				{ id: 'lent', label: t('Lent') },
				{ id: 'borrowed', label: t('Borrowed') },
				{ id: 'overdue', label: overdueCount ? t('Overdue ({count})', { count: overdueCount }) : t('Overdue') },
				{ id: 'returned', label: t('Given back') },
			].map(o => el('option', { value: o.id, selected: state.loan === o.id }, o.label)),
		)

		const selected = state.categories.find(c => c.key === state.category)
		const choiceSelects = (selected ? selected.fields || [] : []).filter(f => f.type === 'choice').map(f =>
			el('select', { 'aria-label': f.label, onchange: e => { state.choices[f.key] = e.target.value; renderGrid() } },
				el('option', { value: '' }, t('{field}: all', { field: f.label })),
				(f.options || []).map(o => el('option', { value: o, selected: state.choices[f.key] === o }, o)),
			))

		const sortSelect = el('select', { 'aria-label': t('Sort by'), onchange: e => { state.sort = e.target.value; savePrefs(); renderGrid() } },
			SORTS().map(o => el('option', { value: o.id, selected: state.sort === o.id }, t('Sort: {column}', { column: o.label }))))
		const directionBtn = el('button', {
			type: 'button', class: 'famstock-direction',
			title: state.sortDesc ? t('Descending') : t('Ascending'),
			'aria-label': state.sortDesc ? t('Descending') : t('Ascending'),
			onclick: () => { state.sortDesc = !state.sortDesc; savePrefs(); render() },
		}, state.sortDesc ? '↓' : '↑')
		const viewSwitch = el('div', { class: 'famstock-view', role: 'group', 'aria-label': t('Display') },
			[{ id: 'cards', icon: '▦', label: t('Cards') }, { id: 'list', icon: '☰', label: t('List') }].map(v =>
				el('button', {
					type: 'button', title: v.label, 'aria-label': v.label,
					class: state.view === v.id ? 'active' : '',
					'aria-pressed': state.view === v.id ? 'true' : 'false',
					onclick: () => { state.view = v.id; savePrefs(); render() },
				}, v.icon)))

		const header = el('header', { class: 'famstock-header' },
			el('h2', {}, t('Family inventory')),
			el('div', { class: 'famstock-actions' },
				el('button', { type: 'button', onclick: () => printLabels(filteredItems()), title: t('Print QR labels for the items shown') }, t('QR labels')),
				el('a', { class: 'button', href: apiBase + '/export.csv', download: true }, t('Export CSV')),
				el('button', { type: 'button', onclick: () => openImportDialog(), title: t('Add items from a CSV, Excel or LibreOffice spreadsheet') }, t('Import')),
				el('button', { class: 'primary', type: 'button', onclick: () => openEditor(null) }, t('+ Add')),
			),
		)

		root.replaceChildren(
			header,
			tabs,
			el('div', { class: 'famstock-filters' }, searchInput, ownerSelect, stateSelect, loanSelect, ...choiceSelects,
				el('span', { class: 'spacer' }), sortSelect, directionBtn, viewSwitch),
			el('div', { class: state.view === 'list' ? 'famstock-list' : 'famstock-grid', id: 'famstock-grid' }),
		)
		renderGrid(items)
	}

	function renderGrid(items) {
		items = items || filteredItems()
		const grid = document.getElementById('famstock-grid')
		if (!grid) return
		if (items.length === 0) {
			grid.replaceChildren(el('div', { class: 'famstock-empty' },
				el('p', {}, state.items.length ? t('No item matches the filters.') : t('The inventory is empty.')),
				el('button', { class: 'primary', type: 'button', onclick: () => openEditor(null) }, t('+ Add an item')),
			))
			return
		}
		if (state.view === 'list') {
			grid.replaceChildren(table(items))
			return
		}
		grid.replaceChildren(...items.map(card))
	}

	/** Compact list: one row per item, sortable by clicking a column header. */
	function table(items) {
		const selected = state.categories.find(c => c.key === state.category)
		const choiceFields = (selected ? selected.fields || [] : []).filter(f => f.type === 'choice')
		const head = (id, label, cls) => {
			const active = state.sort === id
			return el('th', { scope: 'col', class: cls || null, 'aria-sort': active ? (state.sortDesc ? 'descending' : 'ascending') : null },
				id ? el('button', {
					type: 'button', class: 'sort' + (active ? ' active' : ''),
					onclick: () => {
						if (active) state.sortDesc = !state.sortDesc
						else { state.sort = id; state.sortDesc = false }
						savePrefs()
						render()
					},
				}, label, active ? (state.sortDesc ? ' ↓' : ' ↑') : '') : label)
		}
		return el('table', { class: 'famstock-table' },
			el('thead', {}, el('tr', {},
				head(null, '', 'photo'),
				head('name', t('Name')),
				state.category ? null : head('category', t('Category')),
				head('owner', t('Owner')),
				head('size', (selected && selected.sizeLabel) || t('Size')),
				choiceFields.map(f => head(null, f.label)),
				head('location', t('Location')),
				head('state', t('Condition')),
				head('purchaseDate', t('Purchase date'), 'optional'),
				head('price', t('Price'), 'num optional'),
				head(null, t('Loans'), 'optional'),
			)),
			el('tbody', {}, items.map(item => {
				const cat = categoryOf(item)
				const loan = isGivenBack(item) ? null : activeLoan(item)
				return el('tr', { tabindex: 0, onclick: () => openEditor(item), onkeydown: e => { if (e.key === 'Enter') openEditor(item) } },
					el('td', { class: 'photo' }, item.hasPhoto
						? el('img', { src: photoUrl(item, 'thumb'), alt: '', loading: 'lazy' })
						: el('span', { 'aria-hidden': 'true' }, cat.icon || '📦')),
					el('td', {}, el('strong', {}, item.name), item.brand ? el('span', { class: 'brand' }, ' · ' + item.brand) : null,
						item.quantity !== 1 ? el('span', { class: 'qty' }, ' ×' + item.quantity) : null),
					state.category ? null : el('td', {}, cat.name),
					el('td', {}, item.owner || ''),
					el('td', {}, item.size || ''),
					choiceFields.map(f => el('td', {}, (item.extra || {})[f.key] || '')),
					el('td', {}, item.location || ''),
					el('td', {}, el('span', { class: 'state-' + item.state }, (stateById[item.state] || {}).label || '')),
					el('td', { class: 'optional' }, formatDate(item.purchaseDate)),
					el('td', { class: 'num optional' }, item.price === null || item.price === undefined ? '' : formatPrice(item.price)),
					el('td', { class: 'optional loan-cell' + (isOverdue(loan) ? ' overdue' : '') }, isGivenBack(item)
						? '↩ ' + t('Given back')
						: (loan ? (loan.direction === 'lent' ? '🤝 ' : '📥 ') + loan.person + (loan.due ? ' · ' + formatDate(loan.due) : '') : '')),
				)
			})),
		)
	}

	function formatPrice(price) {
		try {
			return Number(price).toLocaleString(locale(), { minimumFractionDigits: 2, maximumFractionDigits: 2 })
		} catch (e) {
			return Number(price).toFixed(2)
		}
	}

	function card(item) {
		const cat = categoryOf(item)
		const st = stateById[item.state]
		const picture = item.hasPhoto
			? el('img', { src: photoUrl(item, 'thumb'), alt: item.name, loading: 'lazy' })
			: el('span', { class: 'placeholder', 'aria-hidden': 'true' }, cat.icon || '📦')

		return el('button', { class: 'famstock-card', type: 'button', onclick: () => openEditor(item), title: t('Edit') },
			el('div', { class: 'photo' }, picture,
				item.quantity !== 1 ? el('span', { class: 'qty' + (item.quantity === 0 ? ' zero' : '') }, '×' + item.quantity) : null),
			el('div', { class: 'body' },
				el('div', { class: 'title' }, item.name),
				item.brand ? el('div', { class: 'brand' }, item.brand) : null,
				el('div', { class: 'meta' },
					item.owner ? el('span', { class: 'chip owner' }, item.owner) : null,
					item.size ? el('span', { class: 'chip' }, item.size) : null,
					st && item.state !== 'good' ? el('span', { class: 'chip state-' + item.state }, st.label) : null,
				),
				loanChip(item),
				item.location ? el('div', { class: 'location' }, '📍 ' + item.location) : null,
			),
		)
	}

	function loanChip(item) {
		if (isGivenBack(item)) {
			const last = item.loans[item.loans.length - 1]
			return el('div', { class: 'loan returned' }, '↩ ' + t('Given back to {person}', { person: last.person }))
		}
		const loan = activeLoan(item)
		if (!loan) return null
		const text = loan.direction === 'lent'
			? t('Lent to {person}', { person: loan.person })
			: t('Borrowed from {person}', { person: loan.person })
		const due = loan.due
			? ' · ' + (isOverdue(loan) ? t('overdue since {date}', { date: formatDate(loan.due) }) : t('until {date}', { date: formatDate(loan.due) }))
			: ''
		return el('div', { class: 'loan ' + loan.direction + (isOverdue(loan) ? ' overdue' : '') }, (loan.direction === 'lent' ? '🤝 ' : '📥 ') + text + due)
	}

	// ---------- categories created by users ----------

	/** Editable list of field definitions [{key, label, type}]; returns {node, get()}. */
	function fieldsEditor(initial) {
		const fields = (initial || []).map(f => Object.assign({}, f))
		const list = el('div', { class: 'famstock-fields-editor' })
		const draw = () => {
			list.replaceChildren(
				...fields.map((f, i) => el('div', { class: 'row' },
					el('input', { type: 'text', value: f.label, maxlength: 100, placeholder: t('e.g. Frame number'), 'aria-label': t('Field name'), oninput: e => { f.label = e.target.value } }),
					el('select', { 'aria-label': t('Type'), onchange: e => { f.type = e.target.value; draw() } },
						FIELD_TYPES().map(o => el('option', { value: o.id, selected: f.type === o.id }, o.label))),
					f.type === 'choice' ? el('input', {
						type: 'text', class: 'options', value: (f.options || []).join(', '),
						placeholder: t('Choices, separated by commas'), 'aria-label': t('Choices, separated by commas'),
						oninput: e => { f.options = splitOptions(e.target.value) },
					}) : null,
					el('button', { type: 'button', class: 'secondary', title: t('Remove'), 'aria-label': t('Remove'), onclick: () => { fields.splice(i, 1); draw() } }, '✕'),
				)),
				el('button', {
					type: 'button',
					onclick: () => { fields.push({ label: '', type: 'text' }); draw(); list.querySelectorAll('.row input')[fields.length - 1]?.focus() },
				}, '+ ' + t('Add a field')),
			)
		}
		draw()
		return {
			node: list,
			get: () => fields.filter(f => f.label.trim() !== '')
				.map(f => Object.assign(f.key ? { key: f.key } : {}, { label: f.label.trim(), type: f.type || 'text' }, f.type === 'choice' ? { options: f.options || [] } : {})),
		}
	}

	function openCategoryDialog() {
		const name = el('input', { type: 'text', maxlength: 100, required: true, placeholder: t('e.g. Roller skates') })
		const icon = el('input', { type: 'text', maxlength: 16, placeholder: '🛼' })
		const sizeLabel = el('input', { type: 'text', maxlength: 100, placeholder: t('e.g. EU size') })
		const sizeHint = el('input', { type: 'text', maxlength: 100, placeholder: t('e.g. 38') })
		const fields = fieldsEditor([])
		const error = el('p', { class: 'famstock-error' })
		const saveBtn = el('button', { type: 'button', class: 'primary' }, t('Create'))
		const dialog = el('dialog', { class: 'famstock-dialog famstock-category-dialog', 'aria-label': t('New category') },
			el('h3', {}, t('New category')),
			el('div', { class: 'famstock-fields' },
				el('label', { class: 'famstock-field' }, el('span', {}, t('Name *')), name),
				el('label', { class: 'famstock-field' }, el('span', {}, t('Icon (emoji)')), icon),
				el('label', { class: 'famstock-field' }, el('span', {}, t('Size label')), sizeLabel),
				el('label', { class: 'famstock-field' }, el('span', {}, t('Size example')), sizeHint),
				el('div', { class: 'famstock-field wide' }, el('span', {}, t('Other information to record')), fields.node,
					el('small', {}, t('Only administrators can change a category once it is created.'))),
			),
			error,
			el('footer', {}, el('span', { class: 'spacer' }),
				el('button', { type: 'button', onclick: () => dialog.close() }, t('Cancel')), saveBtn),
		)
		saveBtn.addEventListener('click', async () => {
			if (!name.value.trim()) {
				error.textContent = t('The name is required.')
				return
			}
			saveBtn.disabled = true
			try {
				const created = await request(categoriesUrl, {
					method: 'POST',
					json: { name: name.value, icon: icon.value, sizeLabel: sizeLabel.value, sizeHint: sizeHint.value, fields: fields.get() },
				})
				state.categories.push(created)
				state.category = created.key
				dialog.close()
				render()
				toast(t('Category created'))
			} catch (e) {
				error.textContent = Object.values(e.errors || {})[0] || e.message
			} finally {
				saveBtn.disabled = false
			}
		})
		dialog.addEventListener('close', () => dialog.remove())
		document.body.append(dialog)
		dialog.showModal()
		name.focus()
	}

	// ---------- loans (edited in the item dialog, saved with the item) ----------

	/** Loan block of the item editor; `loans` is the item's list, changed in place. */
	function loansEditor(loans, isNew, onChange) {
		const box = el('section', { class: 'famstock-loans' })
		let form = null // direction being entered: 'lent' | 'borrowed' | null

		const draw = () => {
			const active = [...loans].reverse().find(l => !l.returned)
			const past = loans.filter(l => l !== active).slice().reverse()
			box.replaceChildren(...[
				el('h4', {}, t('Loans')),
				active ? activeView(active) : null,
				!active && !form ? el('div', { class: 'loan-actions' },
					el('button', { type: 'button', onclick: () => { form = 'lent'; draw() } }, '🤝 ' + t('Lend…')),
					isNew || loans.length === 0 || loans.every(l => l.direction === 'borrowed')
						? el('button', { type: 'button', onclick: () => { form = 'borrowed'; draw() } }, '📥 ' + t('This item is borrowed…'))
						: null,
				) : null,
				form ? loanForm(form) : null,
				past.length ? el('details', { class: 'loan-history' },
					el('summary', {}, t('History ({count})', { count: past.length })),
					el('ul', {}, past.map(l => el('li', {},
						(l.direction === 'lent' ? t('Lent to {person}', { person: l.person }) : t('Borrowed from {person}', { person: l.person })) +
						' · ' + formatDate(l.start) + ' → ' + (l.returned ? formatDate(l.returned) : '…') +
						(l.notes ? ' · ' + l.notes : ''),
					))),
				) : null,
			].filter(Boolean))
		}

		const activeView = loan => el('div', { class: 'loan-active' + (isOverdue(loan) ? ' overdue' : '') },
			el('strong', {}, loan.direction === 'lent'
				? t('Lent to {person}', { person: loan.person })
				: t('Borrowed from {person}', { person: loan.person })),
			el('span', {}, t('Since {date}', { date: formatDate(loan.start) }) +
				(loan.due ? ' · ' + (isOverdue(loan) ? t('overdue since {date}', { date: formatDate(loan.due) }) : t('until {date}', { date: formatDate(loan.due) })) : '')),
			loan.contact ? el('span', {}, '☎ ' + loan.contact) : null,
			loan.notes ? el('span', {}, loan.notes) : null,
			el('div', { class: 'loan-actions' },
				el('button', {
					type: 'button', class: 'primary',
					onclick: () => { loan.returned = today(); onChange(); draw() },
				}, loan.direction === 'lent' ? t('It came back') : t('I gave it back')),
				el('label', {}, t('New return date') + ' ',
					el('input', { type: 'date', value: loan.due || '', min: loan.start, onchange: e => { loan.due = e.target.value || null; onChange(); draw() } })),
			),
		)

		const loanForm = direction => {
			const person = el('input', { type: 'text', maxlength: 100, list: 'famstock-people', required: true })
			const contact = el('input', { type: 'text', maxlength: 200, placeholder: t('Phone or e-mail (optional)') })
			const start = el('input', { type: 'date', value: today() })
			const due = el('input', { type: 'date' })
			const notes = el('input', { type: 'text', maxlength: 1000 })
			const error = el('small', { class: 'error' })
			return el('div', { class: 'loan-form' },
				el('label', { class: 'famstock-field' }, el('span', {}, direction === 'lent' ? t('Lent to *') : t('Borrowed from *')), person),
				el('label', { class: 'famstock-field' }, el('span', {}, t('Contact')), contact),
				el('label', { class: 'famstock-field' }, el('span', {}, t('Since')), start),
				el('label', { class: 'famstock-field' }, el('span', {}, t('To be returned on')), due),
				el('label', { class: 'famstock-field wide' }, el('span', {}, t('Notes')), notes),
				error,
				el('div', { class: 'loan-actions' },
					el('button', {
						type: 'button', class: 'primary',
						onclick: () => {
							if (!person.value.trim()) { error.textContent = t('Enter a name.'); return }
							if (due.value && due.value < start.value) { error.textContent = t('The return date must be after the loan date.'); return }
							loans.push({
								id: newId(), direction, person: person.value.trim(), contact: contact.value.trim(),
								start: start.value || today(), due: due.value || null, returned: null, notes: notes.value.trim(),
							})
							form = null
							onChange()
							draw()
						},
					}, t('OK')),
					el('button', { type: 'button', onclick: () => { form = null; draw() } }, t('Cancel')),
				),
			)
		}

		draw()
		return box
	}

	/** Inputs for the extra fields of a category; values kept in `values` (key => string). */
	function extraFieldsEditor(category, values) {
		return (category.fields || []).map(f => {
			const name = 'extra.' + f.key
			if (f.type === 'bool') {
				const box = el('input', { type: 'checkbox', checked: values[f.key] === '1', onchange: e => { values[f.key] = e.target.checked ? '1' : '' } })
				return el('label', { class: 'famstock-field famstock-check' }, box, el('span', {}, f.label), el('small', { class: 'error', dataset: { for: name } }))
			}
			if (f.type === 'choice') {
				const options = [...(f.options || [])]
				// a value whose option was removed since stays selectable
				if (values[f.key] && !options.includes(values[f.key])) options.push(values[f.key])
				const select = el('select', { onchange: e => { values[f.key] = e.target.value } },
					el('option', { value: '' }, '—'),
					options.map(o => el('option', { value: o, selected: values[f.key] === o }, o)))
				return el('label', { class: 'famstock-field' }, el('span', {}, f.label), select, el('small', { class: 'error', dataset: { for: name } }))
			}
			const input = el('input', {
				type: f.type === 'number' ? 'number' : (f.type === 'date' ? 'date' : 'text'),
				step: f.type === 'number' ? 'any' : null,
				maxlength: f.type === 'text' ? 500 : null,
				value: values[f.key] || '',
				oninput: e => { values[f.key] = e.target.value },
			})
			return el('label', { class: 'famstock-field' }, el('span', {}, f.label), input, el('small', { class: 'error', dataset: { for: name } }))
		})
	}

	// ---------- import from a spreadsheet ----------

	/** Upload, choose which column goes where, check, then add the valid rows as new items. */
	function openImportDialog() {
		let sheet = null // {headers, rows, mapping, targets, truncated}
		let checked = null // result of the dry run for the current mapping
		const fileInput = el('input', { type: 'file', accept: '.csv,.tsv,.txt,.xlsx,.ods,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.oasis.opendocument.spreadsheet' })
		const body = el('div', { class: 'famstock-import' })
		const error = el('p', { class: 'famstock-error', role: 'alert' })
		const checkBtn = el('button', { type: 'button', disabled: true }, t('Check'))
		const importBtn = el('button', { type: 'button', class: 'primary', disabled: true }, t('Import'))
		const dialog = el('dialog', { class: 'famstock-dialog famstock-import-dialog', 'aria-label': t('Import items') },
			el('h3', {}, t('Import items')),
			el('p', {}, t('CSV, Excel (.xlsx) or LibreOffice (.ods) file. The first line holds the column names; each other line becomes a new item. Existing items are not changed.')),
			el('label', { class: 'famstock-field' }, el('span', {}, t('File')), fileInput),
			body,
			error,
			el('footer', {}, el('span', { class: 'spacer' }),
				el('button', { type: 'button', onclick: () => dialog.close() }, t('Cancel')), checkBtn, importBtn),
		)

		const fieldLabel = key => {
			if (key.startsWith('extra.')) {
				const target = sheet.targets.find(x => x.id === 'field:' + key.slice(6))
				return target ? target.label : key.slice(6)
			}
			const target = sheet.targets.find(x => x.id === key)
			return target ? target.label : key
		}

		const drawMapping = () => {
			const sample = column => (sheet.rows.find(r => (r[column] || '') !== '') || [])[column] || ''
			body.replaceChildren(...[
				el('h4', {}, t('Columns')),
				sheet.truncated ? el('p', { class: 'famstock-error' }, t('Only the first 2000 lines will be imported.')) : null,
				el('table', { class: 'famstock-table famstock-mapping' },
					el('thead', {}, el('tr', {}, el('th', {}, t('Column of the file')), el('th', {}, t('Example')), el('th', {}, t('Import into')))),
					el('tbody', {}, sheet.headers.map((header, i) => el('tr', {},
						el('td', {}, header || t('Column {number}', { number: i + 1 })),
						el('td', { class: 'sample' }, sample(i)),
						el('td', {}, el('select', {
							'aria-label': t('Import into'),
							onchange: e => { sheet.mapping[i] = e.target.value; checked = null; drawMapping() },
						},
						el('option', { value: '' }, t('— not imported —')),
						sheet.targets.map(x => el('option', { value: x.id, selected: sheet.mapping[i] === x.id }, x.label)))),
					))),
				),
				checked ? drawPreview() : null,
			].filter(Boolean))
			checkBtn.disabled = false
			importBtn.disabled = !checked || checked.rows.length === checked.skipped
			importBtn.textContent = checked
				? n('famstock', 'Import %n item', 'Import %n items', checked.rows.length - checked.skipped)
				: t('Import')
		}

		const drawPreview = () => {
			const ready = checked.rows.length - checked.skipped
			const catName = key => (state.categories.find(c => c.key === key) || { name: key }).name
			return el('div', { class: 'famstock-import-preview' },
				el('h4', {}, t('Preview')),
				el('p', {}, ready + ' ✓' + (checked.skipped ? ' · ' + checked.skipped + ' ✗ ' + t('(lines with errors are skipped)') : '')),
				el('table', { class: 'famstock-table' },
					el('thead', {}, el('tr', {},
						el('th', {}, t('Line')), el('th', {}, t('Name')), el('th', {}, t('Category')),
						el('th', {}, t('Owner')), el('th', {}, t('Size')), el('th', {}, t('Check')))),
					el('tbody', {}, checked.rows.map(r => el('tr', { class: Object.keys(r.errors).length ? 'invalid' : '' },
						el('td', {}, r.line),
						el('td', {}, r.item.name || ''),
						el('td', {}, catName(r.item.category)),
						el('td', {}, r.item.owner || ''),
						el('td', {}, r.item.size || ''),
						el('td', { class: 'messages' },
							Object.keys(r.errors).length
								? Object.entries(r.errors).map(([k, m]) => el('div', { class: 'famstock-error' }, '✗ ' + fieldLabel(k) + ' : ' + m))
								: el('div', {}, '✓'),
							(r.warnings || []).map(w => el('div', { class: 'warning' }, '⚠ ' + w))),
					))),
				),
			)
		}

		const n = (app, one, many, count) => (window.n
			? window.n(app, one, many, count, undefined, { escape: false })
			: (count === 1 ? one : many).replace('%n', count))

		fileInput.addEventListener('change', async () => {
			const file = fileInput.files[0]
			if (!file) return
			error.textContent = ''
			body.replaceChildren(el('p', {}, t('Reading the file…')))
			sheet = null
			checked = null
			checkBtn.disabled = true
			importBtn.disabled = true
			const form = new FormData()
			form.append('file', file, file.name)
			try {
				sheet = await api('/import/read', { method: 'POST', body: form })
				drawMapping()
			} catch (e) {
				body.replaceChildren()
				error.textContent = Object.values(e.errors || {})[0] || e.message
			}
		})

		const send = dryRun => api('/import', { method: 'POST', json: { rows: sheet.rows, mapping: sheet.mapping, dryRun } })

		checkBtn.addEventListener('click', async () => {
			if (!sheet) return
			error.textContent = ''
			checkBtn.disabled = true
			try {
				checked = await send(true)
				drawMapping()
				dialog.querySelector('.famstock-import-preview')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
			} catch (e) {
				error.textContent = Object.values(e.errors || {})[0] || e.message
			} finally {
				checkBtn.disabled = false
			}
		})

		importBtn.addEventListener('click', async () => {
			if (!sheet || !checked) return
			error.textContent = ''
			importBtn.disabled = true
			checkBtn.disabled = true
			try {
				const result = await send(false)
				dialog.close()
				toast(n('famstock', '%n item imported', '%n items imported', result.created))
				await load()
			} catch (e) {
				error.textContent = Object.values(e.errors || {})[0] || e.message
				importBtn.disabled = false
				checkBtn.disabled = false
			}
		})

		dialog.addEventListener('close', () => dialog.remove())
		document.body.append(dialog)
		dialog.showModal()
	}

	// ---------- QR labels ----------

	function printLabels(items) {
		if (!items.length) {
			toast(t('No item to print.'), true)
			return
		}
		const sheet = el('div', { class: 'famstock-labels', id: 'famstock-labels' },
			items.map(item => {
				const cat = categoryOf(item)
				return el('div', { class: 'famstock-label' },
					qrSvg(itemUrl(item)),
					el('div', { class: 'famstock-label-text' },
						el('strong', {}, item.name),
						el('span', {}, [cat.name, item.size].filter(Boolean).join(' · ')),
						item.owner ? el('span', {}, item.owner) : null,
						el('small', {}, '#' + item.id),
					),
				)
			}),
		)
		document.getElementById('famstock-labels')?.remove()
		document.body.append(sheet)
		document.body.classList.add('famstock-printing')
		const cleanup = () => {
			document.body.classList.remove('famstock-printing')
			sheet.remove()
			window.removeEventListener('afterprint', cleanup)
		}
		window.addEventListener('afterprint', cleanup)
		setTimeout(() => window.print(), 50)
	}

	// ---------- editor ----------

	function openEditor(item) {
		const isNew = !item
		const defaultCategory = state.category || (state.categories[0] && state.categories[0].key) || ''
		const data = item ? Object.assign({}, item) : {
			category: defaultCategory, name: '', brand: '', owner: state.owner || '', size: '',
			quantity: 1, location: '', state: 'good', purchaseDate: '', price: null, notes: '', hasPhoto: false,
			extra: {}, loans: [],
		}
		const extraValues = Object.assign({}, data.extra || {})
		const loans = (data.loans || []).map(l => Object.assign({}, l))
		const extraBox = el('div', { class: 'famstock-fields famstock-extra' })
		let pendingPhoto = null // Blob to upload
		let removePhoto = false

		const field = (label, input, extraClass) =>
			el('label', { class: 'famstock-field' + (extraClass ? ' ' + extraClass : '') }, el('span', {}, label), input,
				el('small', { class: 'error', dataset: { for: input.name } }))

		const datalist = (id, values) => el('datalist', { id }, values.map(v => el('option', { value: v })))

		const categoryChoices = [...state.categories]
		if (item && !categoryChoices.some(c => c.key === item.category)) categoryChoices.push(categoryOf(item))

		const sizeLabel = el('span', {})
		const categorySelect = el('select', { name: 'category' },
			categoryChoices.map(c => el('option', { value: c.key, selected: data.category === c.key }, [c.icon, c.name].filter(Boolean).join(' '))))
		const sizeInput = el('input', { name: 'size', value: data.size || '', maxlength: 50 })
		const updateSizeLabel = () => {
			const c = categoryOf({ category: categorySelect.value })
			sizeLabel.textContent = c.sizeLabel || t('Size')
			sizeInput.placeholder = c.sizeHint || ''
			extraBox.replaceChildren(...extraFieldsEditor(c, extraValues))
		}
		categorySelect.addEventListener('change', updateSizeLabel)

		const qtyInput = el('input', { name: 'quantity', type: 'number', min: 0, max: 9999, value: data.quantity, inputmode: 'numeric' })
		const step = d => () => { qtyInput.value = Math.max(0, (parseInt(qtyInput.value, 10) || 0) + d) }

		const preview = el('div', { class: 'famstock-preview' })
		const removeBtn = el('button', {
			type: 'button', class: 'secondary',
			onclick: () => { pendingPhoto = null; removePhoto = true; fileInput.value = ''; showPreview(null) },
		}, t('Remove picture'))
		const showPreview = src => {
			preview.replaceChildren(src
				? el('img', { src, alt: t('Picture') })
				: el('span', { class: 'placeholder' }, categoryOf({ category: categorySelect.value }).icon || '📦'))
			removeBtn.hidden = !src
		}
		const fileInput = el('input', {
			type: 'file', accept: 'image/*', hidden: true,
			onchange: async e => {
				const file = e.target.files[0]
				if (!file) return
				pendingPhoto = await shrinkImage(file)
				removePhoto = false
				showPreview(URL.createObjectURL(pendingPhoto))
			},
		})

		const form = el('form', { class: 'famstock-form', novalidate: true },
			el('div', { class: 'famstock-photo-block' },
				preview,
				el('div', { class: 'photo-buttons' },
					el('button', { type: 'button', onclick: () => fileInput.click() }, '📷 ' + t('Picture')),
					removeBtn, fileInput,
					!isNew ? el('button', { type: 'button', onclick: () => printLabels([item]) }, t('QR label')) : null),
			),
			el('div', { class: 'famstock-fields' },
				field(t('Category'), categorySelect),
				field(t('Name / model *'), el('input', { name: 'name', value: data.name, required: true, maxlength: 200, placeholder: t('e.g. Running shoes') })),
				field(t('Brand'), el('input', { name: 'brand', value: data.brand || '', maxlength: 100, list: 'famstock-brands' })),
				field(t('Owner'), el('input', { name: 'owner', value: data.owner || '', maxlength: 100, list: 'famstock-owners', placeholder: t('e.g. Emma') })),
				el('label', { class: 'famstock-field' }, sizeLabel, sizeInput, el('small', { class: 'error', dataset: { for: 'size' } })),
				el('label', { class: 'famstock-field' }, el('span', {}, t('Quantity')),
					el('div', { class: 'famstock-qty' },
						el('button', { type: 'button', onclick: step(-1), 'aria-label': t('Less') }, '−'),
						qtyInput,
						el('button', { type: 'button', onclick: step(1), 'aria-label': t('More') }, '+')),
					el('small', { class: 'error', dataset: { for: 'quantity' } })),
				field(t('Location'), el('input', { name: 'location', value: data.location || '', maxlength: 100, list: 'famstock-locations', placeholder: t('e.g. Garage, cellar…') })),
				field(t('Condition'), el('select', { name: 'state' }, STATES.map(s => el('option', { value: s.id, selected: data.state === s.id }, s.label)))),
				field(t('Purchase date'), el('input', { name: 'purchaseDate', type: 'date', value: data.purchaseDate || '' })),
				field(t('Price'), el('input', { name: 'price', type: 'number', min: 0, step: '0.01', inputmode: 'decimal', value: data.price ?? '' })),
				field(t('Notes'), el('textarea', { name: 'notes', rows: 3, maxlength: 5000 }, data.notes || ''), 'wide'),
			),
			extraBox,
			loansEditor(loans, isNew, () => {}),
			el('small', { class: 'error', dataset: { for: 'loans' } }),
			datalist('famstock-people', uniquePeople()),
			datalist('famstock-owners', uniqueValues('owner')),
			datalist('famstock-brands', uniqueValues('brand')),
			datalist('famstock-locations', uniqueValues('location')),
		)

		const saveBtn = el('button', { type: 'button', class: 'primary' }, t('Save'))
		const dialog = el('dialog', { class: 'famstock-dialog', 'aria-label': isNew ? t('New item') : t('Edit item') },
			el('h3', {}, isNew ? t('New item') : t('Edit item')),
			form,
			el('footer', {},
				!isNew ? el('button', { type: 'button', class: 'danger', onclick: () => remove() }, t('Delete')) : null,
				el('span', { class: 'spacer' }),
				el('button', { type: 'button', onclick: () => dialog.close() }, t('Cancel')),
				saveBtn),
		)
		saveBtn.addEventListener('click', e => { e.preventDefault(); save() })
		form.addEventListener('submit', e => { e.preventDefault(); save() })
		dialog.addEventListener('close', () => {
			dialog.remove()
			if (window.location.pathname.match(/\/item\/\d+$/)) {
				window.history.replaceState(null, '', window.location.pathname.replace(/\/item\/\d+$/, '/'))
			}
		})

		updateSizeLabel()
		showPreview(data.hasPhoto ? photoUrl(data, 'full') : null)
		document.body.append(dialog)
		dialog.showModal()

		function showErrors(errors) {
			form.querySelectorAll('small.error').forEach(s => { s.textContent = errors[s.dataset.for] || '' })
		}

		function conflict(err) {
			if (err.current) replaceItem(err.current)
			render()
			dialog.close()
			toast(t('Someone else changed this item meanwhile. Your changes were not saved: here is the current version.'), true)
			if (err.current) openEditor(err.current)
		}

		async function save() {
			const fd = new FormData(form)
			const payload = {}
			for (const key of ['category', 'name', 'brand', 'owner', 'size', 'quantity', 'location', 'state', 'purchaseDate', 'price', 'notes']) {
				payload[key] = fd.get(key) ?? ''
			}
			payload.quantity = payload.quantity === '' ? 0 : Number(payload.quantity)
			payload.extra = Object.fromEntries(Object.entries(extraValues).filter(([, v]) => v !== '' && v !== null && v !== undefined))
			payload.loans = loans
			if (!payload.name.trim()) {
				showErrors({ name: t('The name is required.') })
				return
			}
			if (!isNew) payload.baseRevision = item.revision
			saveBtn.disabled = true
			try {
				let saved = isNew
					? await api('', { method: 'POST', json: payload })
					: await api('/' + item.id, { method: 'PUT', json: payload })
				if (pendingPhoto) {
					const body = new FormData()
					body.append('photo', pendingPhoto, 'photo.jpg')
					try {
						saved = await api('/' + saved.id + '/photo', { method: 'POST', body })
					} catch (e) {
						toast(t('Item saved but the picture failed: {error}', { error: e.message }), true)
					}
				} else if (removePhoto && saved.hasPhoto) {
					saved = await api('/' + saved.id + '/photo', { method: 'DELETE' })
				}
				replaceItem(saved)
				dialog.close()
				render()
				toast(isNew ? t('Item added') : t('Item saved'))
			} catch (e) {
				if (e.status === 409) return conflict(e)
				showErrors(e.errors || {})
				toast(e.message, true)
			} finally {
				saveBtn.disabled = false
			}
		}

		async function remove() {
			if (!window.confirm(t('Delete "{name}"?', { name: item.name }))) return
			try {
				await api('/' + item.id + '?baseRevision=' + item.revision, { method: 'DELETE' })
				state.items = state.items.filter(i => i.id !== item.id)
				dialog.close()
				render()
				toast(t('Item deleted'))
			} catch (e) {
				if (e.status === 409) return conflict(e)
				toast(e.message, true)
			}
		}
	}

	// ---------- boot ----------

	function boot() {
		root = document.getElementById('famstock')
		if (!root) return
		initStates()
		loadPrefs()
		apiBase = root.dataset.apiBase.replace(/\/$/, '')
		categoriesUrl = root.dataset.categoriesUrl
		itemUrlTemplate = root.dataset.itemUrlTemplate
		adminUrl = root.dataset.adminUrl || ''
		const openId = parseInt(root.dataset.openItem || '', 10)
		load().then(() => {
			if (openId) {
				const item = state.items.find(i => i.id === openId)
				if (item) openEditor(item)
				else toast(t('This item no longer exists.'), true)
			}
		}).catch(e => {
			root.replaceChildren(el('p', { class: 'famstock-empty' }, t('Could not load the inventory: {error}', { error: e.message })))
		})
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot)
	else boot()
})()

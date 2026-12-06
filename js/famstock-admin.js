/**
 * Stock administration: categories and allowed group.
 * Every change is saved immediately.
 */
(function () {
	'use strict'

	const APP = 'famstock'
	const t = (text, vars) => (window.t
		? window.t(APP, text, vars, undefined, { escape: false })
		: text.replace(/{(\w+)}/g, (m, k) => (vars && k in vars ? vars[k] : m)))

	let root, base, list, categories = []

	function el(tag, attrs, ...children) {
		const node = document.createElement(tag)
		for (const [key, value] of Object.entries(attrs || {})) {
			if (value === null || value === undefined || value === false) continue
			if (key === 'class') node.className = value
			else if (key.startsWith('on')) node.addEventListener(key.slice(2), value)
			else if (value === true) node.setAttribute(key, '')
			else node.setAttribute(key, value)
		}
		for (const child of children.flat()) {
			if (child === null || child === undefined || child === false) continue
			node.append(child instanceof Node ? child : document.createTextNode(String(child)))
		}
		return node
	}

	async function request(url, method = 'GET', json) {
		const headers = {
			requesttoken: (window.OC && window.OC.requestToken) || document.head.dataset.requesttoken || '',
			Accept: 'application/json',
		}
		const init = { method, headers, credentials: 'same-origin' }
		if (json !== undefined) {
			headers['Content-Type'] = 'application/json'
			init.body = JSON.stringify(json)
		}
		const res = await fetch(url, init)
		let data = null
		try { data = await res.json() } catch (e) { /* empty */ }
		if (!res.ok) {
			const err = new Error((data && data.message) || t('Error {code}', { code: res.status }))
			err.errors = (data && data.errors) || {}
			throw err
		}
		return data
	}

	function status(node, message, isError) {
		node.textContent = message
		node.classList.toggle('error', !!isError)
		clearTimeout(node._timer)
		if (!isError) node._timer = setTimeout(() => { node.textContent = '' }, 2500)
	}

	function firstError(e) {
		const values = Object.values(e.errors || {})
		return values.length ? values[0] : e.message
	}

	const FIELD_TYPES = () => [
		{ id: 'text', label: t('Text') },
		{ id: 'number', label: t('Number') },
		{ id: 'date', label: t('Date') },
		{ id: 'bool', label: t('Yes / no') },
		{ id: 'choice', label: t('List of choices') },
	]

	/** "Sport, City" or one per line -> ['Sport', 'City'] */
	const splitOptions = text => String(text || '').split(/[,\n]/).map(o => o.trim()).filter(Boolean)

	/** Row below a category to edit its extra fields. */
	function fieldsRow(category, msg) {
		const fields = (category.fields || []).map(f => Object.assign({}, f))
		const list = el('div', { class: 'famstock-fields-editor' })
		const draw = () => list.replaceChildren(
			...fields.map((f, i) => el('div', { class: 'row' },
				el('input', { type: 'text', value: f.label, maxlength: 100, placeholder: t('e.g. Frame number'), 'aria-label': t('Field name'), oninput: e => { f.label = e.target.value } }),
				el('select', { 'aria-label': t('Type'), onchange: e => { f.type = e.target.value; draw() } },
					FIELD_TYPES().map(o => el('option', { value: o.id, selected: f.type === o.id }, o.label))),
				f.type === 'choice' ? el('input', {
					type: 'text', class: 'options', value: (f.options || []).join(', '),
					placeholder: t('Choices, separated by commas'), 'aria-label': t('Choices, separated by commas'),
					oninput: e => { f.options = splitOptions(e.target.value) },
				}) : null,
				el('button', { type: 'button', disabled: i === 0, title: t('Move up'), 'aria-label': t('Move up'), onclick: () => { [fields[i - 1], fields[i]] = [fields[i], fields[i - 1]]; draw() } }, '↑'),
				el('button', { type: 'button', class: 'danger', title: t('Remove'), 'aria-label': t('Remove'), onclick: () => { fields.splice(i, 1); draw() } }, '✕'),
				f.key ? el('code', {}, f.key) : null,
			)),
			el('div', { class: 'row' },
				el('button', { type: 'button', onclick: () => { fields.push({ label: '', type: 'text' }); draw() } }, '+ ' + t('Add a field')),
				el('button', {
					type: 'button', class: 'primary',
					onclick: async () => {
						try {
							const payload = fields.filter(f => f.label.trim()).map(f => Object.assign(f.key ? { key: f.key } : {}, { label: f.label.trim(), type: f.type || 'text' }, f.type === 'choice' ? { options: f.options || [] } : {}))
							const saved = await request(base + '/' + category.id, 'PUT', { fields: payload })
							Object.assign(category, saved)
							render()
							status(root.querySelector('#famstock-cat-' + category.id + ' .famstock-admin-status'), t('Saved'))
						} catch (err) {
							status(msg, firstError(err), true)
						}
					},
				}, t('Save the fields')),
			),
			el('small', {}, t('Removing a field hides it; values already entered are kept.')),
		)
		draw()
		return el('tr', { class: 'famstock-fields-row' }, el('td', { colspan: 5 }, list))
	}

	function row(category, index) {
		const msg = el('span', { class: 'famstock-admin-status', 'aria-live': 'polite' })
		const input = (field, attrs) => el('input', Object.assign({
			type: 'text',
			value: category[field] || '',
			'aria-label': attrs.label,
			placeholder: attrs.placeholder || '',
			class: 'field-' + field,
			onchange: async e => {
				try {
					const saved = await request(base + '/' + category.id, 'PUT', { [field]: e.target.value })
					Object.assign(category, saved)
					status(msg, t('Saved'))
				} catch (err) {
					e.target.value = category[field] || ''
					status(msg, firstError(err), true)
				}
			},
		}, attrs.extra || {}))

		const move = async delta => {
			const ids = categories.map(c => c.id)
			const target = index + delta
			if (target < 0 || target >= ids.length) return
			;[ids[index], ids[target]] = [ids[target], ids[index]]
			try {
				categories = await request(base + '/order', 'PUT', { ids })
				render()
			} catch (err) {
				status(msg, firstError(err), true)
			}
		}

		const remove = async () => {
			if (!window.confirm(t('Delete the category "{name}"?', { name: category.name }))) return
			try {
				await request(base + '/' + category.id, 'DELETE')
				categories = categories.filter(c => c.id !== category.id)
				render()
			} catch (err) {
				status(msg, firstError(err), true)
			}
		}

		return el('tr', { id: 'famstock-cat-' + category.id },
			el('td', {}, input('icon', { label: t('Icon'), placeholder: '👟', extra: { maxlength: 16 } })),
			el('td', {}, input('name', { label: t('Name'), extra: { maxlength: 100, required: true } })),
			el('td', {}, input('sizeLabel', { label: t('Size label'), placeholder: t('e.g. EU size'), extra: { maxlength: 100 } })),
			el('td', {}, input('sizeHint', { label: t('Size example'), placeholder: t('e.g. 38'), extra: { maxlength: 100 } })),
			el('td', { class: 'actions' },
				el('button', { type: 'button', title: t('Move up'), 'aria-label': t('Move up'), disabled: index === 0, onclick: () => move(-1) }, '↑'),
				el('button', { type: 'button', title: t('Move down'), 'aria-label': t('Move down'), disabled: index === categories.length - 1, onclick: () => move(1) }, '↓'),
				category.protected
					? el('button', { type: 'button', disabled: true, title: t('Receives the items whose category is unknown: it cannot be deleted.') }, '🔒')
					: el('button', { type: 'button', class: 'danger', title: t('Delete'), 'aria-label': t('Delete'), onclick: remove }, '🗑'),
				el('button', {
					type: 'button',
					title: t('Other information recorded for this category'),
					onclick: e => {
						const tr = e.target.closest('tr')
						const next = tr.nextElementSibling
						if (next && next.classList.contains('famstock-fields-row')) next.remove()
						else tr.after(fieldsRow(category, msg))
					},
				}, t('Fields ({count})', { count: (category.fields || []).length })),
				el('code', { title: t('Identifier used by the API') }, category.key),
				msg,
			),
		)
	}

	function addForm() {
		const msg = el('span', { class: 'famstock-admin-status', 'aria-live': 'polite' })
		const icon = el('input', { type: 'text', maxlength: 16, placeholder: '🛼', 'aria-label': t('Icon') })
		const name = el('input', { type: 'text', maxlength: 100, placeholder: t('e.g. Roller skates'), 'aria-label': t('Name') })
		const sizeLabel = el('input', { type: 'text', maxlength: 100, placeholder: t('e.g. EU size'), 'aria-label': t('Size label') })
		const sizeHint = el('input', { type: 'text', maxlength: 100, placeholder: t('e.g. 38'), 'aria-label': t('Size example') })
		const submit = async e => {
			e.preventDefault()
			try {
				const created = await request(base, 'POST', { icon: icon.value, name: name.value, sizeLabel: sizeLabel.value, sizeHint: sizeHint.value })
				categories.push(created)
				render()
				status(root.querySelector('.famstock-add .famstock-admin-status'), t('Category added'))
			} catch (err) {
				status(msg, firstError(err), true)
			}
		}
		return el('form', { class: 'famstock-add', onsubmit: submit },
			el('h4', {}, t('Add a category')),
			icon, name, sizeLabel, sizeHint,
			el('button', { type: 'submit', class: 'primary' }, t('Add')),
			msg,
		)
	}

	function render() {
		list.replaceChildren(
			el('table', { class: 'famstock-categories-table' },
				el('thead', {}, el('tr', {},
					el('th', {}, t('Icon')), el('th', {}, t('Name')), el('th', {}, t('Size label')),
					el('th', {}, t('Size example')), el('th', {}, ''))),
				el('tbody', {}, categories.map(row)),
			),
			addForm(),
		)
	}

	async function boot() {
		root = document.getElementById('famstock-admin')
		if (!root) return
		base = root.dataset.adminBase.replace(/\/$/, '')
		list = document.getElementById('famstock-categories')

		const group = document.getElementById('famstock-group')
		const groupStatus = document.getElementById('famstock-group-status')
		group.addEventListener('change', async () => {
			try {
				await request(root.dataset.groupUrl, 'PUT', { group: group.value })
				status(groupStatus, t('Saved'))
			} catch (err) {
				status(groupStatus, firstError(err), true)
			}
		})

		try {
			categories = await request(base)
			render()
		} catch (err) {
			list.replaceChildren(el('p', { class: 'famstock-admin-status error' }, firstError(err)))
		}
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot)
	else boot()
})()

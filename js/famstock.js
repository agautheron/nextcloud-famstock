/**
 * FamStock - inventaire familial (chaussures, vélos, skis, chaussures de ski).
 * Vanilla JS, no build step.
 */
(function () {
	'use strict'

	const CATEGORIES = [
		{ id: 'shoes', label: 'Chaussures', icon: '👟', sizeLabel: 'Pointure (EU)', sizeHint: 'ex. 38' },
		{ id: 'bike', label: 'Vélos', icon: '🚲', sizeLabel: 'Taille (cadre / roues)', sizeHint: 'ex. M, 24", 52 cm' },
		{ id: 'ski', label: 'Skis', icon: '🎿', sizeLabel: 'Longueur (cm)', sizeHint: 'ex. 150' },
		{ id: 'ski_boots', label: 'Chaussures de ski', icon: '🥾', sizeLabel: 'Mondopoint / pointure', sizeHint: 'ex. 24.5' },
	]
	const STATES = [
		{ id: 'new', label: 'Neuf' },
		{ id: 'good', label: 'Bon état' },
		{ id: 'used', label: 'Usé' },
		{ id: 'worn', label: 'Très usé' },
		{ id: 'to_give', label: 'À donner / vendre' },
	]
	const catById = Object.fromEntries(CATEGORIES.map(c => [c.id, c]))
	const stateById = Object.fromEntries(STATES.map(s => [s.id, s]))

	const state = {
		items: [],
		category: '',
		search: '',
		owner: '',
		itemState: '',
	}

	let root, apiBase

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

	async function api(path, options = {}) {
		const headers = Object.assign({ requesttoken: requestToken(), Accept: 'application/json' }, options.headers || {})
		const init = Object.assign({}, options, { headers, credentials: 'same-origin' })
		if (options.json !== undefined) {
			init.body = JSON.stringify(options.json)
			headers['Content-Type'] = 'application/json'
			delete init.json
		}
		const res = await fetch(apiBase + path, init)
		let data = null
		try { data = await res.json() } catch (e) { /* empty body */ }
		if (!res.ok) {
			const err = new Error((data && data.message) || ('Erreur ' + res.status))
			err.errors = (data && data.errors) || {}
			throw err
		}
		return data
	}

	function photoUrl(item, size) {
		return apiBase + '/' + item.id + '/photo?size=' + size + '&v=' + item.updatedAt
	}

	function toast(message, isError) {
		const t = el('div', { class: 'famstock-toast' + (isError ? ' error' : '') }, message)
		document.body.append(t)
		setTimeout(() => t.classList.add('visible'), 10)
		setTimeout(() => { t.classList.remove('visible'); setTimeout(() => t.remove(), 300) }, 3500)
	}

	function formatPrice(p) {
		return p === null || p === undefined ? '' : p.toLocaleString('fr-FR', { style: 'currency', currency: 'EUR' })
	}

	function uniqueValues(field) {
		return [...new Set(state.items.map(i => i[field]).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'fr'))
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

	// ---------- data ----------

	async function load() {
		state.items = await api('')
		render()
	}

	function filteredItems() {
		const q = state.search.trim().toLowerCase()
		return state.items.filter(item => {
			if (state.category && item.category !== state.category) return false
			if (state.owner && item.owner !== state.owner) return false
			if (state.itemState && item.state !== state.itemState) return false
			if (q) {
				const hay = [item.name, item.brand, item.owner, item.size, item.location, item.notes].join(' ').toLowerCase()
				if (!hay.includes(q)) return false
			}
			return true
		})
	}

	// ---------- rendering ----------

	function render() {
		const items = filteredItems()
		const countFor = id => state.items.filter(i => !id || i.category === id).length

		const tabs = el('nav', { class: 'famstock-tabs', 'aria-label': 'Catégories' },
			[{ id: '', label: 'Tout', icon: '📦' }, ...CATEGORIES].map(c =>
				el('button', {
					class: 'famstock-tab' + (state.category === c.id ? ' active' : ''),
					type: 'button',
					onclick: () => { state.category = c.id; render() },
				}, el('span', { class: 'icon', 'aria-hidden': 'true' }, c.icon), ' ', c.label,
				el('span', { class: 'count' }, countFor(c.id))),
			),
		)

		const searchInput = el('input', {
			type: 'search', placeholder: 'Rechercher…', value: state.search, 'aria-label': 'Rechercher',
			oninput: e => { state.search = e.target.value; renderGrid() },
		})
		const ownerSelect = el('select', { 'aria-label': 'Propriétaire', onchange: e => { state.owner = e.target.value; renderGrid() } },
			el('option', { value: '' }, 'Tout le monde'),
			uniqueValues('owner').map(o => el('option', { value: o, selected: state.owner === o }, o)),
		)
		const stateSelect = el('select', { 'aria-label': 'État', onchange: e => { state.itemState = e.target.value; renderGrid() } },
			el('option', { value: '' }, 'Tous les états'),
			STATES.map(s => el('option', { value: s.id, selected: state.itemState === s.id }, s.label)),
		)

		const header = el('header', { class: 'famstock-header' },
			el('h2', {}, 'Inventaire familial'),
			el('div', { class: 'famstock-actions' },
				el('a', { class: 'button', href: apiBase + '/export.csv', download: true }, 'Exporter CSV'),
				el('button', { class: 'primary', type: 'button', onclick: () => openEditor(null) }, '+ Ajouter'),
			),
		)

		root.replaceChildren(
			header,
			tabs,
			el('div', { class: 'famstock-filters' }, searchInput, ownerSelect, stateSelect),
			el('div', { class: 'famstock-grid', id: 'famstock-grid' }),
		)
		renderGrid(items)
	}

	function renderGrid(items) {
		items = items || filteredItems()
		const grid = document.getElementById('famstock-grid')
		if (!grid) return
		if (items.length === 0) {
			grid.replaceChildren(el('div', { class: 'famstock-empty' },
				el('p', {}, state.items.length ? 'Aucun article ne correspond aux filtres.' : 'L\'inventaire est vide.'),
				el('button', { class: 'primary', type: 'button', onclick: () => openEditor(null) }, '+ Ajouter un article'),
			))
			return
		}
		grid.replaceChildren(...items.map(card))
	}

	function card(item) {
		const cat = catById[item.category] || { icon: '📦', label: item.category }
		const st = stateById[item.state]
		const picture = item.hasPhoto
			? el('img', { src: photoUrl(item, 'thumb'), alt: item.name, loading: 'lazy' })
			: el('span', { class: 'placeholder', 'aria-hidden': 'true' }, cat.icon)

		return el('button', { class: 'famstock-card', type: 'button', onclick: () => openEditor(item), title: 'Modifier' },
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
				item.location ? el('div', { class: 'location' }, '📍 ' + item.location) : null,
			),
		)
	}

	// ---------- editor ----------

	function openEditor(item) {
		const isNew = !item
		const data = item ? Object.assign({}, item) : {
			category: state.category || 'shoes', name: '', brand: '', owner: state.owner || '', size: '',
			quantity: 1, location: '', state: 'good', purchaseDate: '', price: null, notes: '', hasPhoto: false,
		}
		let pendingPhoto = null // Blob to upload
		let removePhoto = false

		const field = (label, input, extraClass) =>
			el('label', { class: 'famstock-field' + (extraClass ? ' ' + extraClass : '') }, el('span', {}, label), input,
				el('small', { class: 'error', dataset: { for: input.name } }))

		const datalist = (id, values) => el('datalist', { id }, values.map(v => el('option', { value: v })))

		const sizeLabel = el('span', {})
		const categorySelect = el('select', { name: 'category' },
			CATEGORIES.map(c => el('option', { value: c.id, selected: data.category === c.id }, c.icon + ' ' + c.label)))
		const sizeInput = el('input', { name: 'size', value: data.size || '', maxlength: 50 })
		const updateSizeLabel = () => {
			const c = catById[categorySelect.value]
			sizeLabel.textContent = c.sizeLabel
			sizeInput.placeholder = c.sizeHint
		}
		categorySelect.addEventListener('change', updateSizeLabel)

		const qtyInput = el('input', { name: 'quantity', type: 'number', min: 0, max: 9999, value: data.quantity, inputmode: 'numeric' })
		const step = d => () => { qtyInput.value = Math.max(0, (parseInt(qtyInput.value, 10) || 0) + d) }

		const preview = el('div', { class: 'famstock-preview' })
		const showPreview = src => {
			preview.replaceChildren(src
				? el('img', { src, alt: 'Photo' })
				: el('span', { class: 'placeholder' }, (catById[categorySelect.value] || {}).icon || '📦'))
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
		const removeBtn = el('button', {
			type: 'button', class: 'secondary',
			onclick: () => { pendingPhoto = null; removePhoto = true; fileInput.value = ''; showPreview(null) },
		}, 'Retirer la photo')

		const form = el('form', { class: 'famstock-form', novalidate: true },
			el('div', { class: 'famstock-photo-block' },
				preview,
				el('div', { class: 'photo-buttons' },
					el('button', { type: 'button', onclick: () => fileInput.click() }, '📷 Photo'),
					removeBtn, fileInput),
			),
			el('div', { class: 'famstock-fields' },
				field('Catégorie', categorySelect),
				field('Nom / modèle *', el('input', { name: 'name', value: data.name, required: true, maxlength: 200, placeholder: 'ex. Baskets running' })),
				field('Marque', el('input', { name: 'brand', value: data.brand || '', maxlength: 100, list: 'famstock-brands' })),
				field('Propriétaire', el('input', { name: 'owner', value: data.owner || '', maxlength: 100, list: 'famstock-owners', placeholder: 'ex. Léa' })),
				el('label', { class: 'famstock-field' }, sizeLabel, sizeInput, el('small', { class: 'error', dataset: { for: 'size' } })),
				el('label', { class: 'famstock-field' }, el('span', {}, 'Quantité'),
					el('div', { class: 'famstock-qty' },
						el('button', { type: 'button', onclick: step(-1), 'aria-label': 'Moins' }, '−'),
						qtyInput,
						el('button', { type: 'button', onclick: step(1), 'aria-label': 'Plus' }, '+')),
					el('small', { class: 'error', dataset: { for: 'quantity' } })),
				field('Emplacement', el('input', { name: 'location', value: data.location || '', maxlength: 100, list: 'famstock-locations', placeholder: 'ex. Garage, cave…' })),
				field('État', el('select', { name: 'state' }, STATES.map(s => el('option', { value: s.id, selected: data.state === s.id }, s.label)))),
				field('Date d\'achat', el('input', { name: 'purchaseDate', type: 'date', value: data.purchaseDate || '' })),
				field('Prix (€)', el('input', { name: 'price', type: 'number', min: 0, step: '0.01', inputmode: 'decimal', value: data.price ?? '' })),
				field('Notes', el('textarea', { name: 'notes', rows: 3, maxlength: 5000 }, data.notes || ''), 'wide'),
			),
			datalist('famstock-owners', uniqueValues('owner')),
			datalist('famstock-brands', uniqueValues('brand')),
			datalist('famstock-locations', uniqueValues('location')),
		)

		const saveBtn = el('button', { type: 'button', class: 'primary' }, 'Enregistrer')
		const dialog = el('dialog', { class: 'famstock-dialog' },
			el('h3', {}, isNew ? 'Nouvel article' : 'Modifier l\'article'),
			form,
			el('footer', {},
				!isNew ? el('button', { type: 'button', class: 'danger', onclick: () => remove() }, 'Supprimer') : null,
				el('span', { class: 'spacer' }),
				el('button', { type: 'button', onclick: () => dialog.close() }, 'Annuler'),
				saveBtn),
		)
		saveBtn.addEventListener('click', e => { e.preventDefault(); save() })
		form.addEventListener('submit', e => { e.preventDefault(); save() })
		dialog.addEventListener('close', () => dialog.remove())

		updateSizeLabel()
		showPreview(data.hasPhoto ? photoUrl(data, 'full') : null)
		document.body.append(dialog)
		dialog.showModal()

		function showErrors(errors) {
			form.querySelectorAll('small.error').forEach(s => { s.textContent = errors[s.dataset.for] || '' })
		}

		async function save() {
			const fd = new FormData(form)
			const payload = {}
			for (const key of ['category', 'name', 'brand', 'owner', 'size', 'quantity', 'location', 'state', 'purchaseDate', 'price', 'notes']) {
				payload[key] = fd.get(key) ?? ''
			}
			payload.quantity = payload.quantity === '' ? 0 : Number(payload.quantity)
			if (!payload.name.trim()) {
				showErrors({ name: 'Le nom est obligatoire.' })
				return
			}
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
						toast('Article enregistré mais la photo a échoué : ' + e.message, true)
					}
				} else if (removePhoto && saved.hasPhoto) {
					saved = await api('/' + saved.id + '/photo', { method: 'DELETE' })
				}
				const idx = state.items.findIndex(i => i.id === saved.id)
				if (idx >= 0) state.items[idx] = saved
				else state.items.push(saved)
				dialog.close()
				render()
				toast(isNew ? 'Article ajouté' : 'Article enregistré')
			} catch (e) {
				showErrors(e.errors || {})
				toast(e.message, true)
			} finally {
				saveBtn.disabled = false
			}
		}

		async function remove() {
			if (!window.confirm('Supprimer « ' + item.name + ' » ?')) return
			try {
				await api('/' + item.id, { method: 'DELETE' })
				state.items = state.items.filter(i => i.id !== item.id)
				dialog.close()
				render()
				toast('Article supprimé')
			} catch (e) {
				toast(e.message, true)
			}
		}
	}

	// ---------- boot ----------

	function boot() {
		root = document.getElementById('famstock')
		if (!root) return
		apiBase = root.dataset.apiBase.replace(/\/$/, '')
		load().catch(e => {
			root.replaceChildren(el('p', { class: 'famstock-empty' }, 'Impossible de charger l\'inventaire : ' + e.message))
		})
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot)
	else boot()
})()

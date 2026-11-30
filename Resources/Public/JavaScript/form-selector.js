/**
 * Backend UI of the Formcentric form selector: search, filter and pick a form, show its details.
 */
import DocumentService from '@typo3/core/document-service.js';
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';

const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
  '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
}[char]));

const STATE_BADGES = {
  'state.published': 'badge-success',
  'state.unpublished.changes': 'badge-warning',
  'state.checked.out': 'badge-info',
  'state.draft': 'badge-secondary',
  'state.trashed': 'badge-danger',
  'state.archived': 'badge-secondary',
};

class FormSelector {
  constructor(root) {
    this.root = root;
    this.labels = JSON.parse(root.dataset.labels || '{}');
    this.pageId = root.dataset.pageId || '0';
    this.editorUrl = root.dataset.editorUrl || '';
    this.inputs = {
      formId: root.querySelector('.t3js-formcentric-form-id'),
      embedId: root.querySelector('.t3js-formcentric-embed-id'),
      name: root.querySelector('.t3js-formcentric-form-name'),
    };
    this.selectedContainer = root.querySelector('.t3js-formcentric-selected');
    this.browserContainer = root.querySelector('.t3js-formcentric-browser');
    this.filter = { search: '', folder: '', published: 'true', sort: 'changed:desc' };
    this.page = 0;
    this.hasNext = false;
    this.items = [];
    this.searchTimer = null;
    this.selectedDesignLabel = '';

    if (!this.browserContainer) {
      return;
    }
    this.renderBrowser();
    this.loadSelected();
    this.loadFolders();
    this.loadForms(true);
  }

  t(key, ...args) {
    let label = this.labels[key] ?? key;
    args.forEach((arg) => { label = label.replace('%d', arg); });
    return label;
  }

  async request(route, params = {}) {
    const url = new URL(TYPO3.settings.ajaxUrls[route], window.location.origin);
    url.searchParams.set('pageId', this.pageId);
    Object.entries(params).forEach(([key, value]) => url.searchParams.set(key, value));
    const response = await new AjaxRequest(url.toString()).get();
    return response.resolve();
  }

  async errorDetail(error) {
    try {
      const body = await error.response.json();
      return body.error ?? '';
    } catch (ignored) {
      return '';
    }
  }

  renderBrowser() {
    this.browserContainer.innerHTML = `
      <div class="formcentric-connect-selector__toolbar">
        <input type="search" class="form-control form-control-sm t3js-fc-search" placeholder="${escapeHtml(this.t('selector.search'))}">
        <select class="form-select form-select-sm t3js-fc-folder">
          <option value="">${escapeHtml(this.t('selector.allFolders'))}</option>
        </select>
        <select class="form-select form-select-sm t3js-fc-published">
          <option value="true">${escapeHtml(this.t('selector.publishedOnly'))}</option>
          <option value="false">${escapeHtml(this.t('selector.unpublishedOnly'))}</option>
          <option value="">${escapeHtml(this.t('selector.allForms'))}</option>
        </select>
        <select class="form-select form-select-sm t3js-fc-sort">
          <option value="changed:desc">${escapeHtml(this.t('selector.sortChanged'))}</option>
          <option value="form_name:asc">${escapeHtml(this.t('selector.sortNameAsc'))}</option>
          <option value="form_name:desc">${escapeHtml(this.t('selector.sortNameDesc'))}</option>
        </select>
      </div>
      <div class="formcentric-connect-selector__list t3js-fc-list"></div>
      <div class="formcentric-connect-selector__footer">
        <span class="t3js-fc-count"></span>
        <span>
          <button type="button" class="btn btn-default btn-sm t3js-fc-more" hidden>${escapeHtml(this.t('selector.loadMore'))}</button>
          <a class="btn btn-link btn-sm" href="${escapeHtml(this.editorUrl)}" target="_blank" rel="noopener noreferrer">${escapeHtml(this.t('selector.browseAll'))}</a>
        </span>
      </div>`;

    this.list = this.browserContainer.querySelector('.t3js-fc-list');
    this.count = this.browserContainer.querySelector('.t3js-fc-count');
    this.moreButton = this.browserContainer.querySelector('.t3js-fc-more');

    this.browserContainer.querySelector('.t3js-fc-search').addEventListener('input', (event) => {
      window.clearTimeout(this.searchTimer);
      this.searchTimer = window.setTimeout(() => {
        this.filter.search = event.target.value.trim();
        this.loadForms(true);
      }, 300);
    });
    ['folder', 'published', 'sort'].forEach((name) => {
      this.browserContainer.querySelector(`.t3js-fc-${name}`).addEventListener('change', (event) => {
        this.filter[name] = event.target.value;
        this.loadForms(true);
      });
    });
    this.moreButton.addEventListener('click', () => this.loadForms(false));
  }

  async loadFolders() {
    try {
      const data = await this.request('formcentric_connect_folders');
      const select = this.browserContainer.querySelector('.t3js-fc-folder');
      data.content.forEach((folder) => {
        const option = document.createElement('option');
        option.value = folder.id;
        option.textContent = folder.name;
        select.appendChild(option);
      });
    } catch (error) {
      // Folder filter stays limited to "all folders".
    }
  }

  async loadForms(reset) {
    if (reset) {
      this.page = 0;
      this.items = [];
      this.list.innerHTML = `<div class="formcentric-connect-selector__message">…</div>`;
    }
    try {
      const data = await this.request('formcentric_connect_forms', { ...this.filter, page: this.page });
      this.items = this.items.concat(data.content);
      this.hasNext = data.hasNext;
      this.page += 1;
      this.count.textContent = this.t('selector.resultCount', data.totalElements);
      this.renderList();
    } catch (error) {
      const detail = await this.errorDetail(error);
      this.list.innerHTML = `<div class="formcentric-connect-selector__message text-danger">${escapeHtml(this.t('selector.error'))}${detail ? `<br><small>${escapeHtml(detail)}</small>` : ''}</div>`;
      this.moreButton.hidden = true;
    }
  }

  renderList() {
    if (this.items.length === 0) {
      this.list.innerHTML = `<div class="formcentric-connect-selector__message">${escapeHtml(this.t('selector.noForms'))}</div>`;
      this.moreButton.hidden = true;
      return;
    }
    // One row per form, language variants share a parentId and are folded into one row.
    const currentForm = this.inputs.formId.value;
    const groups = new Map();
    this.items.forEach((form) => {
      const key = form.parentId || form.formId;
      if (!groups.has(key)) {
        groups.set(key, []);
      }
      groups.get(key).push(form);
    });
    this.list.innerHTML = [...groups.values()].map((variants) => {
      const form = variants.find((variant) => variant.formId === currentForm) ?? variants[0];
      const active = variants.some((variant) => variant.formId === currentForm);
      const languages = variants.map((variant) => variant.languageLabel).filter(Boolean).join(', ');
      const design = active && this.selectedDesignLabel !== ''
        ? ` <span class="formcentric-connect-selector__item-separator">·</span> <span class="formcentric-connect-selector__design">${escapeHtml(this.selectedDesignLabel)}</span>`
        : '';
      return `
      <div class="formcentric-connect-selector__item${active ? ' formcentric-connect-selector__item--active' : ''}" data-form-id="${escapeHtml(form.formId)}">
        <div class="formcentric-connect-selector__item-main">
          <div class="formcentric-connect-selector__item-name">${escapeHtml(form.name)}${design}</div>
          <div class="formcentric-connect-selector__item-meta">
            ${this.badge(form)} ${escapeHtml(languages)} · ${escapeHtml(form.changed)}${form.folderName ? ' · ' + escapeHtml(form.folderName) : ''}
          </div>
        </div>
        <button type="button" class="btn btn-default btn-sm t3js-fc-select">${escapeHtml(this.t('selector.select'))}</button>
      </div>`;
    }).join('');
    this.moreButton.hidden = !this.hasNext;

    this.list.querySelectorAll('.t3js-fc-select').forEach((button) => {
      button.addEventListener('click', (event) => {
        const row = event.target.closest('[data-form-id]');
        const form = this.items.find((item) => item.formId === row.dataset.formId);
        if (form) {
          this.select(form);
        }
      });
    });
  }

  badge(form) {
    const badgeClass = STATE_BADGES[form.state] ?? 'badge-secondary';
    return `<span class="badge ${badgeClass}">${escapeHtml(form.stateLabel)}</span>`;
  }

  /**
   * Selecting a form loads its details, because the embeds (the design choice) are
   * only delivered by the single form endpoint, not by the forms list.
   */
  async select(form) {
    try {
      const detail = await this.request('formcentric_connect_form', { formId: form.formId });
      const embed = this.defaultEmbed(detail);
      this.setValue(detail.formId, embed?.embedId ?? '', detail.name);
      this.renderSelected(detail);
    } catch (error) {
      this.setValue(form.formId, form.embedId ?? '', form.name);
      this.renderSelected({ formId: form.formId, name: form.name, error: this.t('selector.error') });
    }
  }

  embeds(form) {
    return Array.isArray(form.embeds) ? form.embeds : [];
  }

  defaultEmbed(form) {
    const embeds = this.embeds(form);
    return embeds.find((embed) => embed.defaultEmbed) ?? embeds[0] ?? null;
  }

  /**
   * All embeds of the form, each distinguishable by the label the API delivers.
   */
  embedChoices(form) {
    return this.embeds(form);
  }

  /**
   * The stored embed, or the default embed when the stored one no longer exists.
   */
  selectedEmbed(form) {
    const stored = this.inputs.embedId.value;
    const embeds = this.embeds(form);
    return embeds.find((embed) => embed.embedId === stored) ?? this.defaultEmbed(form);
  }

  /**
   * The label of an embed as delivered by the API, with its design appended when known.
   */
  embedLabel(embed) {
    const label = embed.label || '';
    const design = embed.designLabel || '';
    if (label !== '' && design !== '' && label !== design) {
      return `${label} \u00b7 ${design}`;
    }
    return label || design;
  }

  remove() {
    this.setValue('', '', '');
    this.renderSelected(null);
  }

  setValue(formId, embedId, name) {
    this.inputs.formId.value = formId;
    this.inputs.embedId.value = embedId;
    this.inputs.name.value = name;
    this.inputs.formId.dispatchEvent(new Event('change', { bubbles: true }));
  }

  async loadSelected() {
    const formId = this.inputs.formId.value;
    if (formId === '') {
      this.renderSelected(null);
      return;
    }
    try {
      const form = await this.request('formcentric_connect_form', { formId });
      this.renderSelected(form);
    } catch (error) {
      const message = error?.response?.status === 404 ? this.t('selector.notFound') : this.t('selector.error');
      this.renderSelected({ formId, name: this.inputs.name.value, error: message });
    }
  }

  renderSelected(form) {
    if (form === null) {
      this.selectedDesignLabel = '';
      this.selectedContainer.innerHTML = `<span class="text-body-secondary">${escapeHtml(this.t('selector.noneSelected'))}</span>`;
      this.refreshList();
      return;
    }
    const embed = form.error ? null : this.selectedEmbed(form);
    this.selectedDesignLabel = embed !== null ? this.embedLabel(embed) : '';
    const embedFallback = embed !== null && this.inputs.embedId.value !== '' && this.inputs.embedId.value !== embed.embedId;
    if (embed !== null && this.inputs.embedId.value !== embed.embedId) {
      this.inputs.embedId.value = embed.embedId;
    }
    const choices = form.error ? [] : this.embedChoices(form);
    let designRow = null;
    if (choices.length > 1) {
      designRow = `<select class="form-select form-select-sm t3js-fc-design">${choices.map((choice) => {
        const selected = choice.embedId === embed?.embedId;
        return `<option value="${escapeHtml(choice.embedId)}"${selected ? ' selected' : ''}>${escapeHtml(this.embedLabel(choice))}</option>`;
      }).join('')}</select>`;
    } else if (embed !== null && this.embedLabel(embed) !== '') {
      designRow = escapeHtml(this.embedLabel(embed));
    }
    // unpublished language variants are grayed out
    const languages = embed !== null && Array.isArray(embed.languages) && embed.languages.length > 0
      ? embed.languages.map((language) => language.published
          ? escapeHtml(language.label)
          : `<span class="formcentric-connect-selector__unpublished">${escapeHtml(language.label)}</span>`).join(', ')
      : escapeHtml(form.languageLabel);
    const rows = form.error ? '' : [
      ['label.formLanguage', languages],
      designRow !== null ? ['label.design', designRow] : null,
      ['label.embedId', escapeHtml(embed?.embedId ?? '')],
      embed?.created ? ['label.created', escapeHtml(embed.created)] : null,
      ['label.status', this.badge(form)],
    ].filter(Boolean).map(([key, value]) => `<dt>${escapeHtml(this.t(key))}:</dt><dd>${value}</dd>`).join('');

    const editorUrl = form.editorUrl ?? `${this.editorUrl}forms/all/${encodeURIComponent(form.formId)}/create`;
    let message = '';
    if (form.error) {
      message = `<p class="text-danger">${escapeHtml(form.error)}</p>`;
    } else if (embed === null) {
      message = `<p class="formcentric-connect-selector__message--warning">${escapeHtml(this.t('selector.noEmbed'))}</p>`;
    } else if (embedFallback) {
      message = `<p class="formcentric-connect-selector__message--warning">${escapeHtml(this.t('selector.embedFallback'))}</p>`;
    }
    const title = embed !== null && embed.label ? embed.label : form.name;
    this.selectedContainer.innerHTML = `
      <div class="formcentric-connect-selector__card-header">
        <h4 class="formcentric-connect-selector__card-title">${escapeHtml(title)}</h4>
      </div>
      ${message}
      ${form.error ? '' : `<dl class="formcentric-connect-selector__details">${rows}</dl>`}
      <div class="formcentric-connect-selector__actions">
        <a class="btn btn-default btn-sm" href="${escapeHtml(editorUrl)}" target="_blank" rel="noopener noreferrer">${escapeHtml(this.t('selector.openInFormcentric'))}</a>
        <button type="button" class="btn btn-default btn-sm t3js-fc-remove">${escapeHtml(this.t('selector.remove'))}</button>
      </div>`;
    this.selectedContainer.querySelector('.t3js-fc-remove').addEventListener('click', () => this.remove());
    const designSelect = this.selectedContainer.querySelector('.t3js-fc-design');
    if (designSelect) {
      designSelect.addEventListener('change', (event) => {
        this.inputs.embedId.value = event.target.value;
        this.inputs.formId.dispatchEvent(new Event('change', { bubbles: true }));
        this.renderSelected(form);
      });
    }
    this.refreshList();
  }

  /**
   * Re-renders the list so the active row shows the selected design.
   */
  refreshList() {
    if (this.list && this.items.length > 0) {
      this.renderList();
    }
  }
}

const initialize = () => {
  document.querySelectorAll('.formcentric-connect-selector').forEach((element) => {
    if (element.dataset.initialized !== '1') {
      element.dataset.initialized = '1';
      new FormSelector(element);
    }
  });
};

DocumentService.ready().then(initialize);

export default { initialize };

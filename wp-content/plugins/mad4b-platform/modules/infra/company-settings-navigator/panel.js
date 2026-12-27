(() => {
  const root = document.querySelector('.jet-engine-options-page-wrap');
  if (!root || !window.companySettingsGroups) return;
  const node = (tag, text) => {
    const item = document.createElement(tag);
    if (text) item.textContent = text;
    return item;
  };
  const panel = node('nav');
  panel.className = 'company-settings-panel';
  panel.setAttribute('aria-label', 'Configure settings');
  for (const [group, fields] of Object.entries(window.companySettingsGroups)) {
    const card = node('section');
    card.append(node('h2', group));
    for (const [label, key] of Object.entries(fields)) {
      const field = root.querySelector('#' + CSS.escape(key) + ',[name="' + key + '"],[name^="' + key + '["]');
      if (!field) continue;
      const control = field.closest('.cx-control') || field;
      const btn = node('button', label);
      btn.type = 'button';
      const value = node('span');
      const sync = () => {
        if (field.tagName === 'SELECT') value.textContent = field.selectedOptions[0]?.text || '';
        else if (field.type === 'number') value.textContent = field.value;
      };
      sync();
      control.addEventListener('change', sync);
      control.addEventListener('input', sync);
      btn.append(value);
      btn.addEventListener('click', () => {
        const target = [...control.querySelectorAll('input:not([type=hidden]),select,textarea,button,a[href]'), field]
          .find(el => el.getClientRects().length && !el.disabled && el.tabIndex >= 0) || control;
        if (target.tabIndex < 0) target.tabIndex = -1;
        target.focus({preventScroll:true});
        target.scrollIntoView({block:'center'});
      });
      card.append(btn);
    }
    if (card.childElementCount > 1) panel.append(card);
  }
  if (panel.children.length) root.prepend(panel);
})();

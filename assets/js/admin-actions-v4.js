/* CompuCiber Deltron Sync — formularios y consultas administrativas.
 * Los controladores PHP conservan sus permisos, nonces y validaciones.
 * Si una escritura o consulta API es incierta, el respaldo es una navegación GET,
 * nunca un segundo POST. Sólo los simuladores locales pueden reenviarse.
 */
(function () {
  'use strict';

  var canEnhance = !!(window.fetch && window.FormData && window.DOMParser && window.URL);
  if (!canEnhance) {
    // El guardado masivo depende de JS para serializar los selectores de fila.
    // Si el navegador no admite fetch, conservar el POST clásico.
    document.addEventListener('submit', function (event) {
      var form = event.target;
      if (form.id !== 'ccds-category-bulk-form') return;
      var changes = categoryChanges(form);
      if (!changes.length) { event.preventDefault(); return; }
      var field = document.createElement('input');
      field.type = 'hidden'; field.name = 'ccds_category_changes'; field.value = JSON.stringify(changes);
      form.appendChild(field);
    });
    return;
  }

  var busy = false;
  var fallbackKey = 'ccds-admin-fallback';
  var wrapSelector = '#wpbody-content > .wrap, #wpbody-content .wrap';
  var panelSelector = '.ccds-action-card, .ccds-api-card, .ccds-panel, .card, .postbox';
  var noticeSelector = '.notice-success, .notice-error, .notice-warning, .notice-info, .updated, .error';

  function root(doc) {
    return doc.querySelector(wrapSelector);
  }

  function pageSlug(url) {
    return new URL(url, window.location.href).searchParams.get('page');
  }

  function safePage(url) {
    var target = new URL(url, window.location.href);
    return target.origin === window.location.origin &&
      /\/admin\.php$/.test(target.pathname) &&
      pageSlug(target.href) === pageSlug(window.location.href);
  }

  function cleanText(value) {
    return String(value || '').replace(/\s+/g, ' ').trim();
  }

  function feedback(element, message, kind, reloadUrl) {
    var parent = element instanceof HTMLFormElement ? element : element && element.parentNode;
    if (!parent) return;
    var previous = Array.from(parent.children).find(function (child) {
      return child.classList.contains('ccds-save-feedback');
    });
    if (previous) previous.remove();
    var alert = document.createElement('div');
    alert.className = 'notice notice-' + kind + ' inline ccds-save-feedback';
    alert.setAttribute('role', kind === 'error' ? 'alert' : 'status');
    var text = document.createElement('p');
    text.textContent = message;
    alert.appendChild(text);
    if (reloadUrl) {
      var link = document.createElement('a');
      link.className = 'button';
      link.href = reloadUrl;
      link.dataset.ccdsNative = '1';
      link.textContent = 'Recargar sin repetir la operación';
      alert.appendChild(link);
    }
    parent.insertBefore(alert, element instanceof HTMLFormElement ? element.firstChild : element);
  }

  function categoryChanges(form) {
      var changes = [];
      var manager = form.closest('#ccds-category-manager');
      if (manager) manager.querySelectorAll('form.ccds-category-form').forEach(function (rowForm) {
        var category = rowForm.querySelector('[name="ccds_deltron_category"]');
        var select = rowForm.querySelector('[name="ccds_wc_category_id"]');
        if (!category || !select) return;
        var original = Array.from(select.options).find(function (option) { return option.defaultSelected; });
        var old = Number(original ? original.value : 0);
        var dest = Number(select.value);
        if (old !== dest) changes.push({category: category.value, old: old, dest: dest});
      });
      return changes;
  }

  function nativeSubmit(form, submitter) {
    form.dataset.ccdsNativeSubmit = '1';
    if (typeof form.requestSubmit === 'function') {
      if (submitter && submitter.form === form) {
        form.requestSubmit(submitter);
      } else {
        form.requestSubmit();
      }
      return;
    }
    if (submitter && submitter.name) {
      var input = document.createElement('input');
      input.type = 'hidden';
      input.name = submitter.name;
      input.value = submitter.value;
      form.appendChild(input);
    }
    HTMLFormElement.prototype.submit.call(form);
  }

  // Claves semánticas, sin utilizar contraseñas, nonces ni valores comerciales.
  function formKey(form) {
    if (form.id) return 'id:' + form.id;
    var names = ['action', 'option_page', 'page', 'ccds_promo_review', 'ccds_promo_lifecycle', 'promo_mode', 'ccds_operation', 'ccds_item_id',
      'ccds_snapshot_id', 'ccds_product_id', 'product_id', 'ccds_run_id', 'ccds_daily_run_id', 'ccds_deltron_category',
      'ccds_source_brand', 'ccds_scope', 'ccds_rule_type', 'ccds_rule_id'];
    var hidden = names.map(function (name) {
      var input = form.querySelector('input[type="hidden"][name="' + name + '"]');
      return input ? name + ':' + input.value : '';
    }).filter(Boolean).join('|');
    var fields = Array.from(form.elements).map(function (input) {
      return input.type === 'hidden' ? '' : input.name;
    }).filter(Boolean).join('|');
    return (form.getAttribute('method') || 'get') + '|' + hidden + '|' + fields;
  }

  function sectionKey(node) {
    if (node.id) return 'id:' + node.id;
    var heading = node.querySelector('h1, h2, h3, summary');
    if (heading) return node.tagName + ':' + cleanText(heading.textContent);
    if (node.matches('form')) return 'form:' + formKey(node);
    return node.tagName + ':' + node.className;
  }

  function detailKey(node) {
    var panel = node.closest(panelSelector);
    var row = node.closest('tr');
    var trail = [];
    for (var part = node; part && part !== panel; part = part.parentElement) {
      if (part.tagName === 'DETAILS') {
        var summary = Array.from(part.children).find(function (child) { return child.tagName === 'SUMMARY'; });
        trail.unshift(cleanText(summary && summary.textContent).replace(/\(página \d+\)/i, ''));
      }
    }
    return (panel ? sectionKey(panel) : '') + '|' +
      (row ? cleanText(row.cells[0] && row.cells[0].textContent) : '') + '|' + trail.join('/');
  }

  function collectDetails(container) {
    var values = new Map();
    container.querySelectorAll('details').forEach(function (node) {
      var key = detailKey(node);
      if (!values.has(key)) values.set(key, []);
      values.get(key).push(node.open);
    });
    return values;
  }

  function restoreDetails(container, values) {
    container.querySelectorAll('details').forEach(function (node) {
      var list = values.get(detailKey(node));
      // Mantener la elección anterior; reveal() abre la herramienta enviada.
      // Los desplegables nuevos mantienen el estado decidido por el servidor.
      if (list && list.length) node.open = list.shift();
    });
  }

  function collectDrafts(container, submittedKey) {
    var drafts = new Map();
    container.querySelectorAll('form').forEach(function (form) {
      var key = formKey(form);
      if (key === submittedKey || drafts.has(key)) return;
      var values = [];
      Array.from(form.elements).forEach(function (input, index) {
        if (!input.name || /confirm/i.test(input.name) || ['hidden', 'password', 'file', 'submit', 'button', 'reset'].includes(input.type)) return;
        if (input.type === 'checkbox' || input.type === 'radio') {
          if (input.checked !== input.defaultChecked) values.push([index, input.name, 'checked', input.checked]);
        } else if (input.tagName === 'SELECT') {
          var options = Array.from(input.options);
          if (options.some(function (option) { return option.selected !== option.defaultSelected; })) {
            values.push([index, input.name, 'selected', options.filter(function (option) { return option.selected; }).map(function (option) { return option.value; })]);
          }
        } else if (input.value !== input.defaultValue) {
          values.push([index, input.name, 'value', input.value]);
        }
      });
      if (values.length) drafts.set(key, values);
    });
    return drafts;
  }

  function restoreDrafts(container, drafts) {
    container.querySelectorAll('form').forEach(function (form) {
      var values = drafts.get(formKey(form));
      if (!values) return;
      values.forEach(function (entry) {
        var input = form.elements[entry[0]];
        if (!input || input.name !== entry[1]) return;
        if (entry[2] === 'selected' && input.tagName === 'SELECT') {
          Array.from(input.options).forEach(function (option) {
            option.selected = entry[3].includes(option.value);
          });
        } else {
          input[entry[2]] = entry[3];
        }
      });
    });
  }

  function findForm(container, key) {
    if (!key) return null;
    return Array.from(container.querySelectorAll('form')).find(function (form) {
      return formKey(form) === key;
    }) || null;
  }

  function findPanel(container, key) {
    if (!key) return null;
    return Array.from(container.querySelectorAll(panelSelector)).find(function (panel) {
      return sectionKey(panel) === key;
    }) || null;
  }

  // Reconciliar bloques del servidor. Los bloques idénticos se conservan;
  // los modificados reciben HTML y nonces nuevos sin sustituir toda la página.
  function reconcile(current, incoming, submittedKey) {
    var old = Array.from(current.children);
    var used = new Set();
    var desired = new Set();
    var cursor = current.firstElementChild;
    Array.from(incoming.children).forEach(function (next) {
      var key = sectionKey(next);
      var match = old.find(function (node) {
        return !used.has(node) && sectionKey(node) === key && !node.classList.contains('ccds-save-feedback');
      });
      var node;
      if (match) {
        used.add(match);
        var containsSubmitted = submittedKey && (match.matches('form') && formKey(match) === submittedKey || findForm(match, submittedKey));
        if (match.matches('.ccds-tool-grid, .ccds-test-panel') && next.matches('.ccds-tool-grid, .ccds-test-panel')) {
          reconcile(match, next, submittedKey);
          node = match;
        } else if (match.isEqualNode(next) && !containsSubmitted) {
          node = match;
        } else {
          node = document.importNode(next, true);
        }
      } else {
        node = document.importNode(next, true);
      }
      desired.add(node);
      if (node !== cursor) current.insertBefore(node, cursor);
      cursor = node.nextElementSibling;
    });
    old.forEach(function (node) {
      if (node.parentNode === current && !desired.has(node)) node.remove();
    });
  }

  function reveal(node) {
    for (var parent = node; parent; parent = parent.parentElement) {
      if (parent.tagName === 'DETAILS') parent.open = true;
    }
  }

  function applyResponse(html, finalUrl, context) {
    if (!safePage(finalUrl)) throw new Error('La respuesta no corresponde a esta herramienta.');
    var target = new URL(finalUrl, window.location.href);
    var parsed = new DOMParser().parseFromString(html, 'text/html');
    var incoming = root(parsed);
    var current = root(document);
    if (!incoming || !current || !incoming.querySelector('h1')) {
      throw new Error('WordPress no devolvió una pantalla válida del plugin.');
    }
    if (cleanText(incoming.querySelector('h1').textContent) !== cleanText(current.querySelector('h1').textContent)) {
      throw new Error('La pantalla recibida no coincide con el panel actual.');
    }
    incoming.querySelectorAll('script').forEach(function (node) { node.remove(); });
    var externalNotices = Array.from(current.children).filter(function (node) {
      return node.matches('.notice:not(.inline):not(.ccds-operation-feedback):not(.ccds-result-alert):not(.settings-error):not(.ccds-save-feedback)');
    });
    var details = collectDetails(current);
    var drafts = collectDrafts(current, context.formKey);
    if (context.formKey === 'id:ccds-category-bulk-form') {
      current.querySelectorAll('form.ccds-category-form').forEach(function (form) { drafts.delete(formKey(form)); });
    }
    var scrollX = window.scrollX;
    var scrollY = window.scrollY;
    var oldAnchor = findForm(current, context.formKey) || findPanel(current, context.panelKey);
    var offset = oldAnchor ? oldAnchor.getBoundingClientRect().top : null;
    // Capturar avisos propios que el PHP devuelve al principio del panel.
    // No copiar avisos de otros plugins ni inventar un éxito si no existe.
    var notices = Array.from(incoming.children).filter(function (node) {
      return node.matches('.ccds-operation-feedback, .ccds-result-alert, .settings-error');
    });
    reconcile(current, incoming, context.formKey);
    var heading = current.querySelector('h1');
    var header = heading && (heading.closest('.ccds-page-header') || heading);
    if (header) {
      externalNotices.reverse().forEach(function (notice) {
        if (!notice.isConnected && !Array.from(current.children).some(function (node) { return node.isEqualNode(notice); })) {
          header.insertAdjacentElement('afterend', notice);
        }
      });
    }
    restoreDetails(current, details);
    restoreDrafts(current, drafts);
    var form = findForm(current, context.formKey);
    var panel = findPanel(current, context.panelKey);
    var active = form || panel;
    if (active) {
      reveal(active);
      var local = panel || active.parentElement;
      var hasLocal = local && local.querySelector(noticeSelector);
      var localNotices = local ? Array.from(local.querySelectorAll('.ccds-operation-feedback, .settings-error')) : [];
      var globalNotices = Array.from(current.children).filter(function (node) {
        return notices.some(function (notice) { return node.isEqualNode(notice); });
      });
      var official = globalNotices.concat(localNotices).filter(function (node, index, all) {
        return all.indexOf(node) === index && node !== active && !node.contains(active);
      });
      if (official.length) {
        // El aviso real queda junto al control que originó el envío, incluso
        // cuando está dentro de una tabla de categorías o un desplegable.
        official.reverse().forEach(function (notice) {
          notice.classList.add('ccds-save-feedback');
          notice.setAttribute('role', notice.matches('.notice-error, .error') ? 'alert' : 'status');
          var noticeTarget = active.matches('details') ? (active.querySelector('.ccds-details-body') || active) : active;
          var first = noticeTarget.firstChild;
          if (noticeTarget.matches('details')) {
            var summary = noticeTarget.querySelector('summary');
            first = summary ? summary.nextSibling : first;
          }
          noticeTarget.insertBefore(notice, first);
        });
      } else if (!hasLocal) {
        feedback(active, 'Respuesta recibida. Revisa el resultado de esta sección.', 'info');
      }
    }
    if (context.hash) target.hash = context.hash;
    target.searchParams.delete('ccds_refresh');
    window.history[context.navigation ? 'pushState' : 'replaceState'](window.history.state, '', target.href);
    if (context.hash && context.navigation) {
      var hashTarget = document.getElementById(context.hash.slice(1));
      if (hashTarget) {
        reveal(hashTarget);
        hashTarget.scrollIntoView({ block: 'start' });
        return;
      }
    }
    if (active && offset !== null && offset >= -100 && offset < window.innerHeight) {
      window.scrollTo(scrollX, window.scrollY + active.getBoundingClientRect().top - offset);
    } else {
      window.scrollTo(scrollX, scrollY);
    }
  }

  function safeReload(element, url, error) {
    var target = window.location.href;
    try { if (url && safePage(url)) target = url; } catch (e) { /* GET a la pantalla actual */ }
    var message = 'No se pudo confirmar la operación (' + error.message +
      '). Se recargará la pantalla sin repetir la solicitud. Revisa el resultado antes de volver a ejecutar.';
    feedback(element, message, 'warning', target);
    // Guardar únicamente el aviso, nunca el formulario ni credenciales.
    try {
      window.sessionStorage.setItem(fallbackKey, JSON.stringify({
        page: pageSlug(target), message: message
      }));
    } catch (storageError) {
      // Si no se puede conservar el aviso, permitir una recarga manual segura.
      return;
    }
    if (navigator.onLine !== false) {
      var reload = new URL(target, window.location.href);
      reload.searchParams.set('ccds_refresh', Date.now().toString());
      window.location.replace(reload.href);
    }
  }

  function contextFor(element) {
    var form = element instanceof HTMLFormElement ? element : null;
    var panel = element.closest(panelSelector);
    return {
      formKey: form ? formKey(form) : '',
      panelKey: panel ? sectionKey(panel) : '',
      hash: '',
      navigation: false
    };
  }

  async function request(element, url, options, context, onFailure) {
    if (busy) return;
    busy = true;
    var indicator = document.createElement('span');
    indicator.className = 'ccds-ajax-loading';
    indicator.setAttribute('role', 'status');
    indicator.textContent = context.settings ? 'Guardando…' : 'Procesando…';
    element.setAttribute('aria-busy', 'true');
    if (element instanceof HTMLFormElement) {
      var actions = element.querySelector('.ccds-form-actions');
      (actions || element).appendChild(indicator);
    } else {
      element.insertAdjacentElement('afterend', indicator);
    }
    var finalUrl = url;
    try {
      var response = await fetch(url, Object.assign({
        credentials: 'same-origin', redirect: 'follow', cache: 'no-store',
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      }, options));
      finalUrl = response.url || url;
      if (!response.ok) throw new Error('HTTP ' + response.status);
      var html = await response.text();
      // El indicador no forma parte de la pantalla confirmada por el servidor.
      indicator.remove();
      element.removeAttribute('aria-busy');
      applyResponse(html, finalUrl, context);
    } catch (error) {
      indicator.remove();
      element.removeAttribute('aria-busy');
      onFailure(error, finalUrl);
    } finally {
      indicator.remove();
      element.removeAttribute('aria-busy');
      busy = false;
    }
  }

  document.addEventListener('submit', function (event) {
    var form = event.target;
    var current = root(document);
    if (!(form instanceof HTMLFormElement) || !current || !current.contains(form) ||
        form.dataset.ccdsNativeSubmit === '1' || form.dataset.ccdsNative === '1' || event.defaultPrevented) return;
    // El panel de identidad tiene su propio controlador JSON y respaldo GET.
    if (form.id === 'ccds-identity-form') return;
    var method = (form.getAttribute('method') || 'get').toUpperCase();
    if (method !== 'GET' && method !== 'POST') return;
    var submitter = event.submitter || null;
    var url = new URL((submitter && submitter.getAttribute('formaction')) || form.getAttribute('action') || window.location.href, window.location.href);
    if (url.origin !== window.location.origin || form.target || (submitter && submitter.formTarget)) return;
    var data = new FormData(form);
    if (submitter && submitter.name) data.append(submitter.name, submitter.value);
    if (form.id === 'ccds-category-bulk-form') {
      event.preventDefault();
      if (busy) return;
      var changes = categoryChanges(form);
      if (!changes.length) { feedback(form, 'No hay equivalencias modificadas en esta página.', 'info'); return; }
      data.append('ccds_category_changes', JSON.stringify(changes));
    }
    if (method === 'GET') {
      url.search = '';
      data.forEach(function (value, name) { if (typeof value === 'string') url.searchParams.append(name, value); });
      if (!safePage(url.href)) return;
    } else {
      var action = String(data.get('action') || '');
      var localPreview = form.dataset.ccdsAjaxMode === 'preview' && safePage(url.href);
      var inlineProbe = safePage(url.href) && ((form.id === 'ccds-point-probe-form' && action === 'ccds_point_probe_inline') || (form.id === 'ccds-promo-evidence-form' && action === 'ccds_promo_evidence_inline') || (form.id === 'ccds-promo-daily-pilot-form' && action === 'ccds_promo_daily_pilot_inline'));
      var optionsForm = /\/options\.php$/.test(url.pathname) && String(data.get('option_page') || '').indexOf('ccds_') === 0;
      if (!localPreview && !inlineProbe && !optionsForm && !(/\/admin-post\.php$/.test(url.pathname) && action.indexOf('ccds_') === 0)) return;
    }
    event.preventDefault();
    if (busy) return;
    var context = contextFor(form);
    context.hash = url.hash;
    context.settings = form.dataset.ccdsAjaxMode === 'settings' || /\/options\.php$/.test(url.pathname);
    request(form, url.href, method === 'GET' ? { method: 'GET' } : { method: 'POST', body: data }, context, function (error, finalUrl) {
      if (method === 'GET') {
        window.location.assign(url.href);
      } else if (localPreview) {
        feedback(form, 'No se pudo cargar la simulación. Usando el envío normal de WordPress…', 'warning');
        nativeSubmit(form, submitter);
      } else {
        safeReload(form, finalUrl, error);
      }
    });
  });

  // Paginación, búsqueda limpia, análisis y gestión dentro de la misma pantalla.
  // Los enlaces a otras pantallas o a WooCommerce conservan la navegación normal.
  document.addEventListener('click', function (event) {
    var link = event.target.closest && event.target.closest('a[href]');
    var current = root(document);
    if (!link || !current || !current.contains(link) || event.defaultPrevented ||
        link.dataset.ccdsNative === '1' || link.target || link.hasAttribute('download') ||
        event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    var href = link.getAttribute('href');
    if (!href || href.charAt(0) === '#' || !safePage(link.href)) return;
    var url = new URL(link.href);
    // Sólo navegación de lectura. Nunca interceptar acciones por GET con nonce.
    if (url.searchParams.has('action') || url.searchParams.has('_wpnonce')) return;
    event.preventDefault();
    if (busy) return;
    var context = contextFor(link);
    context.navigation = true;
    context.hash = url.hash;
    request(link, url.href, { method: 'GET' }, context, function () {
      window.location.assign(url.href);
    });
  });

  window.addEventListener('popstate', function () {
    // El historial del navegador siempre vuelve a una lectura del servidor.
    var url = new URL(window.location.href);
    url.searchParams.set('ccds_refresh', Date.now().toString());
    window.location.replace(url.href);
  });

  function showFallback() {
    try {
      var stored = JSON.parse(window.sessionStorage.getItem(fallbackKey) || 'null');
      if (!stored || stored.page !== pageSlug(window.location.href)) return;
      window.sessionStorage.removeItem(fallbackKey);
      var current = root(document);
      if (current) feedback(current.querySelector('h1').closest('.ccds-page-header') || current.querySelector('h1'), stored.message, 'warning');
    } catch (error) { /* almacenamiento no disponible */ }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', showFallback);
  } else {
    showFallback();
  }
})();

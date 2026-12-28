/* Translates text that scripts add to the page. Same rules as includes/i18n.php. */
(function () {
  'use strict';

  var data = window.MM_I18N;
  window.mmT = function (text) { return text; };
  if (!data) return;

  var patterns = data.patterns.map(function (p) { return [new RegExp(p[0], 'u'), p[1]]; });
  var has = Object.prototype.hasOwnProperty;

  function translate(text) {
    if (!/[a-z]/i.test(text)) return text;
    var m = /^(\s*)([\s\S]*?)(\s*)$/.exec(text);
    var clean = m[2].replace(/\s+/g, ' ');
    var result = has.call(data.text, clean) ? data.text[clean] : null;
    for (var i = 0; result === null && i < patterns.length; i++) {
      var parts = patterns[i][0].exec(clean);
      if (parts) {
        result = patterns[i][1].replace(/\$(\d)|\{(\d)\}/g, function (all, copy, again) {
          return again ? translate(parts[again] || '') : (parts[copy] || '');
        });
      }
    }
    if (result === null) {
      [' · ', ' — '].some(function (separator) {
        if ((' ' + clean + ' ').indexOf(separator) === -1) return false;
        result = (' ' + clean + ' ').split(separator).map(translate).join(separator).trim();
        return true;
      });
    }
    return result === null ? text : m[1] + result + m[3];
  }
  window.mmT = translate;

  var ATTRIBUTES = ['placeholder', 'title', 'aria-label'];

  function translateNode(node) {
    if (node.nodeType === 3) {
      var parent = node.parentElement;
      if (!parent || /^(SCRIPT|STYLE|TEXTAREA)$/.test(parent.tagName)) return;
      var text = translate(node.data);
      if (text === node.data) return;
      // The value sent to the server must stay English
      if (parent.tagName === 'OPTION' && !parent.hasAttribute('value')) parent.setAttribute('value', node.data.trim());
      node.data = text;
      return;
    }
    if (node.nodeType !== 1 || /^(SCRIPT|STYLE)$/.test(node.tagName)) return;
    ATTRIBUTES.forEach(function (name) {
      var value = node.getAttribute(name);
      if (value) {
        var text = translate(value);
        if (text !== value) node.setAttribute(name, text);
      }
    });
    for (var child = node.firstChild; child; child = child.nextSibling) translateNode(child);
  }

  new MutationObserver(function (changes) {
    changes.forEach(function (change) {
      if (change.type === 'characterData') translateNode(change.target);
      else change.addedNodes.forEach(translateNode);
    });
  }).observe(document.documentElement, { childList: true, characterData: true, subtree: true });
})();

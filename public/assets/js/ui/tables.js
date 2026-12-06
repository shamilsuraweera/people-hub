// Copy each header's text onto its cells so a table can become a card list on phones (CSS reads data-label).
export function labelTables(root) {
  root.querySelectorAll('table.table').forEach(table => {
    const heads = [...table.querySelectorAll('thead th')].map(th => th.textContent.trim());
    table.querySelectorAll('tbody tr').forEach(tr => {
      [...tr.children].forEach((td, i) => {
        if (td.colSpan === 1 && td.tagName === 'TD' && !td.hasAttribute('data-label') && heads[i]) td.setAttribute('data-label', heads[i]);
      });
    });
  });
}

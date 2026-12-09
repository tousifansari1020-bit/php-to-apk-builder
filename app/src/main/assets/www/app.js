function addRecord() {
  const input = document.getElementById('itemInput');
  const val = input.value.trim();
  if (!val) return;
  const li = document.createElement('li');
  li.textContent = val;
  document.getElementById('recordList').prepend(li);
  input.value = '';
}
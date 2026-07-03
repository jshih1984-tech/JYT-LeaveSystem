<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { api, download, fetchBlob, getToken, setToken } from './services/api';

const views = [
  { id: 'dashboard', label: '狀態列表' },
  { id: 'request', label: '請假申請' },
  { id: 'statistics', label: '每月請假統計圖' },
  { id: 'holidays', label: '國定假日', adminOnly: true },
  { id: 'mail-test', label: '寄信測試', adminOnly: true },
  { id: 'database', label: '員工假別資料', adminOnly: true }
];

const leaveTypes = ['事假', '病假', '婚假', '喪假', '產假', '產檢假', '陪產檢假', '生理假', '家庭照顧假', '公假', '特休假'];
const numberColumns = new Set([
  'seniority_years',
  'annual_leave_calculated_hours',
  'sick_leave',
  'personal_leave',
  'marriage_leave',
  'bereavement_leave',
  'maternity_leave',
  'prenatal_checkup_leave',
  'paternity_prenatal_checkup_leave',
  'menstrual_leave',
  'family_care_leave',
  'official_leave',
  'annual_leave'
]);
const editableEmployeeColumns = new Set([
  'actual_approver_name',
  'secondary_approver_name',
  'sick_leave',
  'personal_leave',
  'marriage_leave',
  'bereavement_leave',
  'maternity_leave',
  'prenatal_checkup_leave',
  'paternity_prenatal_checkup_leave',
  'menstrual_leave',
  'family_care_leave',
  'official_leave',
  'annual_leave'
]);
const halfHourLeaveColumns = new Set(['personal_leave', 'sick_leave', 'official_leave', 'annual_leave']);

const login = reactive({ username: 'aj002', password: '1234' });
const testAccounts = [
  { name: 'JYTAdmin', username: 'JYTAdmin', password: '1234', role: 'admin' },
  { name: '孫敬桓', username: 'aj002', password: '1234', role: 'General Manager' },
  { name: '江俞臻', username: 'aj003', password: '1234', role: 'manager' },
  { name: '駱啟銘', username: 'aj009', password: '1234', role: 'manager' },
  { name: '石竹桓', username: 'aj152', password: '1234', role: 'employee' },
  { name: '李宜玟', username: 'aj156', password: '1234', role: 'employee' }
];
const user = ref(null);
const activeView = ref('dashboard');
const balances = ref([]);
const requests = ref([]);
const employees = ref([]);
const holidays = ref([]);
const monthlyStats = ref({ year: new Date().getFullYear(), months: [], leaveTypes: [] });
const editingEmployee = ref('');
const editingHoliday = ref(null);
const holidayCalendarYear = ref(new Date().getFullYear());
const isSubmittingRequest = ref(false);
const isSendingMailTest = ref(false);
const toast = ref('');
const mailTestResult = ref(null);
const attachmentPreview = reactive({
  isOpen: false,
  name: '',
  mimeType: '',
  url: ''
});

const requestForm = reactive({
  type: '',
  start: '',
  end: '',
  amount: '',
  delegate: '',
  reason: '',
  attachments: []
});
const holidayForm = reactive({
  date: '',
  name: '',
  type: 'solar',
  lunarMonth: '',
  lunarDay: '',
  isActive: true,
  note: ''
});
const mailTestForm = reactive({
  recipientEmail: '',
  subject: '[線上簽核系統] SMTP 測試信',
  message: '這是一封 SMTP 測試信，不會建立請假單。'
});

const managerRoles = ['manager', 'Deputy Manager', 'Deputy General Manager', 'General Manager', 'admin'];
const approverRoles = ['manager', 'Deputy Manager', 'Deputy General Manager', 'General Manager'];
const departmentApproverRoles = ['manager', 'Deputy Manager'];
const seniorApproverRoles = ['Deputy General Manager', 'General Manager'];
const canManage = computed(() => managerRoles.includes(user.value?.role));
const canAdmin = computed(() => user.value?.role === 'admin');
const visibleViews = computed(() => views.filter((view) => {
  if (view.adminOnly) return canAdmin.value;
  if (view.managerOnly) return canManage.value;
  return true;
}));
const databaseColumns = computed(() => {
  const columns = Object.keys(employees.value[0] || {});
  const preferredColumns = [
    'employee_no',
    'employee_name',
    'email',
    'department',
    'role',
    'manager_name',
    'actual_approver_name',
    'secondary_approver_name',
    'hire_date',
    'seniority_years',
    'gender'
  ];

  return [
    ...preferredColumns.filter((column) => columns.includes(column)),
    ...columns.filter((column) => !preferredColumns.includes(column))
  ];
});
const editableColumns = computed(() => databaseColumns.value.filter((column) => editableEmployeeColumns.has(column)));
const delegateOptions = computed(() => {
  const sameDepartmentEmployees = employees.value.filter((employee) => (
    employee.employee_name &&
    employee.employee_name !== user.value?.name &&
    employee.department === user.value?.department
  ));

  const candidates = sameDepartmentEmployees.length
    ? sameDepartmentEmployees
    : employees.value.filter((employee) => (
      employee.employee_name &&
      employee.employee_name !== user.value?.name &&
      employee.department !== user.value?.department &&
      approverRoles.includes(employee.role)
    ));

  return candidates.map((employee) => employee.employee_name);
});
const managerOptions = computed(() => {
  const managers = employees.value.filter((employee) => approverRoles.includes(employee.role));
  if (departmentApproverRoles.includes(user.value?.role)) {
    return managers
      .filter((employee) => seniorApproverRoles.includes(employee.role))
      .map((employee) => employee.employee_name)
      .filter((name) => name && name !== user.value?.name);
  }

  const sameDepartmentManagers = managers.filter((employee) => employee.department === user.value?.department);

  return (sameDepartmentManagers.length ? sameDepartmentManagers : managers)
    .map((employee) => employee.employee_name)
    .filter((name) => name && name !== user.value?.name);
});
const pendingRequests = computed(() => requests.value.filter((request) => request.status === '待簽核'));
const currentEmployee = computed(() => employees.value.find((employee) => employee.employee_name === user.value?.name));
const autoApprovalPath = computed(() => {
  const employee = currentEmployee.value;
  if (!employee) return [];

  return [employee.actual_approver_name || employee.manager_name, employee.secondary_approver_name]
    .filter((name, index, names) => name && names.indexOf(name) === index);
});
const invalidApprovalNames = computed(() => autoApprovalPath.value.filter((name) => {
  const approver = employees.value.find((employee) => employee.employee_name === name);
  return !approver || !approverRoles.includes(approver.role);
}));

function toNumber(value) {
  const numberValue = Number(value);
  return Number.isFinite(numberValue) ? numberValue : 0;
}

function toDateKey(date) {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function observedDateFor(dateKey) {
  const date = new Date(`${dateKey}T00:00:00`);
  const day = date.getDay();
  if (day === 6) {
    date.setDate(date.getDate() - 1);
  } else if (day === 0) {
    date.setDate(date.getDate() + 1);
  }

  return toDateKey(date);
}

function normalizeBalance(item) {
  return {
    ...item,
    total: toNumber(item.total),
    used: toNumber(item.used),
    pending: toNumber(item.pending),
    available: toNumber(item.available),
    hoursPerDay: toNumber(item.hoursPerDay) || 8,
    minRequestHours: toNumber(item.minRequestHours) || 1
  };
}

const usedHours = computed(() => balances.value.reduce((sum, item) => sum + toNumber(item.used), 0));
const availableHours = computed(() => balances.value.reduce((sum, item) => {
  const available = item.available ?? (toNumber(item.total) - toNumber(item.used));
  return sum + toNumber(available);
}, 0));
const usedHoursLabel = computed(() => formatOneDecimal(usedHours.value));
const availableHoursLabel = computed(() => formatOneDecimal(availableHours.value));
const availableRequestLeaveTypes = computed(() => balances.value
  .filter((item) => toNumber(item.available ?? (toNumber(item.total) - toNumber(item.used))) > 0)
  .map((item) => item.type));
const selectedLeaveBalance = computed(() => balances.value.find((item) => item.type === requestForm.type));
const selectedLeaveAvailableHours = computed(() => {
  if (!selectedLeaveBalance.value) return 0;
  const available = selectedLeaveBalance.value.available
    ?? (toNumber(selectedLeaveBalance.value.total) - toNumber(selectedLeaveBalance.value.used));
  return Math.max(0, toNumber(available));
});
const selectedRequestUnit = computed(() => selectedLeaveBalance.value?.requestUnit || 'hour');
const selectedRequiresAttachment = computed(() => Boolean(selectedLeaveBalance.value?.requiresAttachment));
const selectedHoursPerDay = computed(() => selectedLeaveBalance.value?.hoursPerDay || 8);
const activeHolidayDates = computed(() => new Set(
  holidays.value
    .filter((holiday) => holiday.isActive)
    .map((holiday) => observedDateFor(holiday.date))
));
const selectedDateDays = computed(() => {
  if (!requestForm.start || !requestForm.end) return 0;
  const start = new Date(`${requestForm.start}T00:00:00`);
  const end = new Date(`${requestForm.end}T00:00:00`);
  if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime()) || end < start) return 0;

  let workDays = 0;
  const cursor = new Date(start);
  while (cursor <= end) {
    const day = cursor.getDay();
    const dateKey = toDateKey(cursor);
    if (day !== 0 && day !== 6 && !activeHolidayDates.value.has(dateKey)) {
      workDays += 1;
    }
    cursor.setDate(cursor.getDate() + 1);
  }

  return workDays;
});
const selectedDateRangeHours = computed(() => selectedDateDays.value * selectedHoursPerDay.value);
const selectedDateMinHours = computed(() => {
  if (!selectedDateDays.value) return selectedLeaveBalance.value?.minRequestHours || 1;

  const minHours = selectedLeaveBalance.value?.minRequestHours || 1;
  return ((selectedDateDays.value - 1) * selectedHoursPerDay.value) + minHours;
});
const selectedRequestUnitLabel = computed(() => selectedRequestUnit.value === 'day' ? '天數' : '時數');
const selectedRequestAvailableAmount = computed(() => {
  if (selectedRequestUnit.value === 'day') {
    return selectedLeaveAvailableHours.value / selectedHoursPerDay.value;
  }

  return selectedLeaveAvailableHours.value;
});
const selectedRequestMinAmount = computed(() => {
  if (selectedDateDays.value && selectedRequestUnit.value === 'day') {
    return selectedDateDays.value;
  }
  if (selectedDateDays.value) {
    return selectedDateMinHours.value;
  }

  const minHours = selectedLeaveBalance.value?.minRequestHours || 1;
  if (selectedRequestUnit.value === 'day') {
    return minHours / selectedHoursPerDay.value;
  }

  return minHours;
});
const selectedRequestMaxAmount = computed(() => {
  const availableAmount = selectedRequestAvailableAmount.value;
  if (!selectedDateDays.value) return availableAmount;

  const dateAmount = selectedRequestUnit.value === 'day'
    ? selectedDateDays.value
    : selectedDateRangeHours.value;

  return Math.min(availableAmount, dateAmount);
});
const selectedRequestStep = computed(() => selectedRequestUnit.value === 'day'
  ? 1
  : Number(selectedLeaveBalance.value?.minRequestHours || 1));
const requestedHours = computed(() => {
  const amount = Number(requestForm.amount) || 0;
  return selectedRequestUnit.value === 'day' ? amount * selectedHoursPerDay.value : amount;
});
const isRequestAmountMatchedToDates = computed(() => {
  if (!selectedDateDays.value || !requestForm.amount) return true;
  if (selectedRequestUnit.value === 'day') {
    return requestedHours.value === selectedDateRangeHours.value;
  }

  return requestedHours.value >= selectedDateMinHours.value && requestedHours.value <= selectedDateRangeHours.value;
});
const isRequestFormComplete = computed(() => Boolean(
  requestForm.type &&
  requestForm.start &&
  requestForm.end &&
  requestForm.amount &&
  requestForm.delegate &&
  autoApprovalPath.value.length > 0 &&
  invalidApprovalNames.value.length === 0 &&
  requestForm.reason &&
  (!selectedRequiresAttachment.value || requestForm.attachments.length > 0) &&
  isRequestAmountMatchedToDates.value
));
const dashboardTitle = computed(() => '狀態列表');
const leaveBalanceLabel = computed(() => `${user.value?.name || '員工'} 休假剩餘天數`);
const priorityLeaveTypes = ['特休假', '事假', '病假', '公假', '家庭照顧假'];
const monthlyStatRows = computed(() => monthlyStats.value.months || []);
const maxMonthlyApprovedHours = computed(() => Math.max(
  1,
  ...monthlyStatRows.value.map((month) => toNumber(month.approvedHours))
));
const totalApprovedHours = computed(() => monthlyStatRows.value
  .reduce((sum, month) => sum + toNumber(month.approvedHours), 0));
const totalPendingHours = computed(() => monthlyStatRows.value
  .reduce((sum, month) => sum + toNumber(month.pendingHours), 0));
const totalRequestCount = computed(() => monthlyStatRows.value
  .reduce((sum, month) => sum + toNumber(month.requestCount), 0));
const busiestMonth = computed(() => monthlyStatRows.value.reduce((current, month) => (
  toNumber(month.approvedHours) > toNumber(current?.approvedHours) ? month : current
), monthlyStatRows.value[0] || null));
const topLeaveTypes = computed(() => (monthlyStats.value.leaveTypes || []).slice(0, 5));
function formatOneDecimal(value) {
  if (value === '-' || value === null || value === undefined || value === '') return value;
  const numberValue = Number(value);
  if (!Number.isFinite(numberValue)) return value;

  return Number.isInteger(numberValue) ? String(numberValue) : numberValue.toFixed(1);
}

function monthlyBarWidth(month) {
  const hours = toNumber(month.approvedHours);
  if (hours <= 0) return 0;

  return Math.max(4, (hours / maxMonthlyApprovedHours.value) * 100);
}

function toLeaveBalanceRow(item) {
  const usedHours = toNumber(item.used);
  const reservedHours = toNumber(item.pending);
  const availableHours = Math.max(0, toNumber(item.available ?? (toNumber(item.total) - usedHours - reservedHours)));
  const usedDays = usedHours / 8;
  const reservedDays = reservedHours / 8;
  const availableDays = availableHours / 8;

  return {
    type: item.type,
    usedDays: formatOneDecimal(usedDays),
    reservedDays: formatOneDecimal(reservedDays),
    availableDays: formatOneDecimal(availableDays),
    usedHours: formatOneDecimal(usedHours),
    reservedHours: formatOneDecimal(reservedHours),
    availableHours: formatOneDecimal(availableHours)
  };
}
const leaveBalanceRows = computed(() => {
  const rows = balances.value.map(toLeaveBalanceRow);
  const existingTypes = new Set(rows.map((row) => row.type));
  const placeholderRows = priorityLeaveTypes
    .filter((type) => !existingTypes.has(type))
    .map((type) => ({
      type,
      usedDays: '-',
      reservedDays: '-',
      availableDays: '-',
      usedHours: '-',
      reservedHours: '-',
      availableHours: '-',
      isPlaceholder: true
    }));

  return [...rows, ...placeholderRows].sort((a, b) => {
  const aIndex = priorityLeaveTypes.indexOf(a.type);
  const bIndex = priorityLeaveTypes.indexOf(b.type);
  const aRank = aIndex === -1 ? priorityLeaveTypes.length : aIndex;
  const bRank = bIndex === -1 ? priorityLeaveTypes.length : bIndex;

  return aRank - bRank;
  });
});
const approvalDebugRows = computed(() => requests.value.map((request) => ({
  request_no: request.id,
  employee: request.employee,
  leave_type: request.type,
  current_approval_step: request.currentApprovalStep || '-',
  leave_request_approvals: (request.approvals || [])
    .map((approval) => approvalStepText(approval))
    .join(' | ') || '-'
})));
const sortedHolidays = computed(() => [...holidays.value].sort((a, b) => a.date.localeCompare(b.date)));
const solarHolidays = computed(() => sortedHolidays.value.filter((holiday) => holiday.type !== 'lunar'));
const lunarFestivalHolidays = computed(() => sortedHolidays.value.filter((holiday) => holiday.type === 'lunar'));
const calendarWeekdays = ['日', '一', '二', '三', '四', '五', '六'];
const holidayYears = computed(() => {
  const years = new Set([holidayCalendarYear.value, new Date().getFullYear()]);
  holidays.value.forEach((holiday) => {
    years.add(Number(holiday.date.slice(0, 4)));
    years.add(Number(observedDateFor(holiday.date).slice(0, 4)));
  });

  return [...years].sort((a, b) => a - b);
});
const calendarHolidayMaps = computed(() => {
  const original = new Map();
  const observed = new Map();

  holidays.value
    .filter((holiday) => holiday.isActive)
    .forEach((holiday) => {
      addHolidayToMap(original, holiday.date, holiday);
      addHolidayToMap(observed, observedDateFor(holiday.date), holiday);
    });

  return { original, observed };
});
const holidayCalendarMonths = computed(() => Array.from({ length: 12 }, (_, monthIndex) => {
  const year = Number(holidayCalendarYear.value);
  const firstDay = new Date(year, monthIndex, 1);
  const daysInMonth = new Date(year, monthIndex + 1, 0).getDate();
  const cells = Array.from({ length: firstDay.getDay() }, () => null);

  for (let day = 1; day <= daysInMonth; day += 1) {
    const date = new Date(year, monthIndex, day);
    const dateKey = toDateKey(date);
    const originalHolidays = calendarHolidayMaps.value.original.get(dateKey) || [];
    const observedHolidays = calendarHolidayMaps.value.observed.get(dateKey) || [];

    cells.push({
      day,
      dateKey,
      isWeekend: date.getDay() === 0 || date.getDay() === 6,
      originalHolidays,
      observedHolidays,
      isOriginalHoliday: originalHolidays.length > 0,
      isObservedHoliday: observedHolidays.length > 0,
      isObservedOnly: observedHolidays.some((holiday) => holiday.date !== dateKey),
    });
  }

  return {
    key: `${year}-${monthIndex + 1}`,
    label: `${monthIndex + 1} 月`,
    cells,
  };
}));

function approvalStepText(approval) {
  const decidedAt = approval.decidedAt ? ` @ ${approval.decidedAt}` : '';
  return `#${approval.step} ${approval.approver} (${approval.type}, ${approval.status}${decidedAt})`;
}

function addHolidayToMap(map, dateKey, holiday) {
  const list = map.get(dateKey) || [];
  list.push(holiday);
  map.set(dateKey, list);
}

function holidayDisplayName(holiday) {
  const prefix = holiday.type === 'lunar' ? '農曆' : '西元';
  return `${prefix}：${holiday.name}`;
}

function calendarCellTitle(cell) {
  if (!cell) return '';
  const labels = [];
  if (cell.isWeekend) labels.push('週六/週日');
  cell.originalHolidays.forEach((holiday) => labels.push(`原始假日 ${holidayDisplayName(holiday)}`));
  cell.observedHolidays
    .filter((holiday) => holiday.date !== cell.dateKey)
    .forEach((holiday) => labels.push(`實際扣假 ${holidayDisplayName(holiday)}（原始 ${holiday.date}）`));

  return labels.join('；');
}

function calendarCellClasses(cell) {
  if (!cell) return ['empty'];

  return {
    weekend: cell.isWeekend,
    'calendar-original-holiday': cell.isOriginalHoliday,
    'calendar-observed-holiday': cell.isObservedHoliday,
    'calendar-observed-only': cell.isObservedOnly,
  };
}

function statusClass(status) {
  return {
    '待簽核': 'status-pending',
    '已核准': 'status-approved',
    '已退回': 'status-rejected'
  }[status] || 'status-default';
}

function canDecideRequest(request) {
  return canManage.value && request.status === '待簽核';
}

function notify(message) {
  toast.value = message;
  window.setTimeout(() => {
    toast.value = '';
  }, 2600);
}

function fillTestAccount(account) {
  login.username = account.username;
  login.password = account.password;
}

function updateRequestAttachments(event) {
  requestForm.attachments = Array.from(event.target.files || []);
}

async function downloadAttachment(attachment) {
  await download(attachment.url, attachment.name);
}

async function previewAttachment(attachment) {
  closeAttachmentPreview();
  const blob = await fetchBlob(attachment.url);
  attachmentPreview.name = attachment.name;
  attachmentPreview.mimeType = attachment.mimeType || blob.type;
  attachmentPreview.url = URL.createObjectURL(blob);
  attachmentPreview.isOpen = true;
}

function closeAttachmentPreview() {
  if (attachmentPreview.url) {
    URL.revokeObjectURL(attachmentPreview.url);
  }
  attachmentPreview.isOpen = false;
  attachmentPreview.name = '';
  attachmentPreview.mimeType = '';
  attachmentPreview.url = '';
}

function overlapConflictMessage() {
  if (!requestForm.start || !requestForm.end) return '';
  const start = new Date(requestForm.start);
  const end = new Date(requestForm.end);
  const sameDayRequest = requestForm.start === requestForm.end && selectedDateDays.value === 1;
  let sameDayHours = requestedHours.value;

  for (const request of requests.value) {
    if (request.employee !== user.value?.name || !['待簽核', '已核准'].includes(request.status)) {
      continue;
    }

    const requestStart = new Date(request.start);
    const requestEnd = new Date(request.end);
    const isOverlapping = requestStart <= end && requestEnd >= start;
    if (!isOverlapping) {
      continue;
    }

    const isSameSingleDate = sameDayRequest
      && request.start === requestForm.start
      && request.end === requestForm.start;
    if (!isSameSingleDate) {
      return '此日期區間已有待簽核或已核准請假，請勿重複申請';
    }

    if (request.type === requestForm.type) {
      return '同一天已有相同假別的待簽核或已核准申請，請勿重複申請';
    }

    sameDayHours += toNumber(request.hours);
  }

  if (sameDayHours > selectedHoursPerDay.value) {
    return `同一天請假累計不可超過 ${selectedHoursPerDay.value} 小時`;
  }

  return '';
}

function syncRequestLeaveType() {
  if (requestForm.type && !availableRequestLeaveTypes.value.includes(requestForm.type)) {
    requestForm.type = '';
  }
}

function resetHolidayForm() {
  Object.assign(holidayForm, {
    date: '',
    name: '',
    type: 'solar',
    lunarMonth: '',
    lunarDay: '',
    isActive: true,
    note: ''
  });
  editingHoliday.value = null;
}

function startNewHoliday(type) {
  resetHolidayForm();
  holidayForm.type = type;
}

function editHoliday(holiday) {
  editingHoliday.value = holiday.id;
  Object.assign(holidayForm, {
    date: holiday.date,
    name: holiday.name,
    type: holiday.type || 'solar',
    lunarMonth: holiday.lunarMonth || '',
    lunarDay: holiday.lunarDay || '',
    isActive: holiday.isActive,
    note: holiday.note || ''
  });
}

async function saveHoliday(type = holidayForm.type) {
  holidayForm.type = type;
  if (!holidayForm.date || !holidayForm.name) {
    notify('請填寫假日日期與名稱');
    return;
  }
  if (type === 'lunar' && (!holidayForm.lunarMonth || !holidayForm.lunarDay)) {
    notify('請填寫農曆月日與對應西元日期');
    return;
  }

  const payload = {
    date: holidayForm.date,
    name: holidayForm.name,
    type,
    lunarMonth: type === 'lunar' ? Number(holidayForm.lunarMonth) : null,
    lunarDay: type === 'lunar' ? Number(holidayForm.lunarDay) : null,
    isActive: holidayForm.isActive,
    note: holidayForm.note
  };
  const path = editingHoliday.value ? `/holidays/${editingHoliday.value}` : '/holidays';
  const method = editingHoliday.value ? 'PATCH' : 'POST';
  const holiday = await api(path, {
    method,
    body: JSON.stringify(payload)
  });

  if (editingHoliday.value) {
    holidays.value = holidays.value.map((item) => item.id === holiday.id ? holiday : item);
  } else {
    holidays.value = [...holidays.value, holiday];
  }
  resetHolidayForm();
  notify('國定假日已儲存');
}

async function deleteHoliday(holiday) {
  await api(`/holidays/${holiday.id}`, {
    method: 'DELETE',
    body: '{}'
  });
  holidays.value = holidays.value.filter((item) => item.id !== holiday.id);
  if (editingHoliday.value === holiday.id) {
    resetHolidayForm();
  }
  notify('國定假日已刪除');
}

async function sendMailTest() {
  if (isSendingMailTest.value) return;
  if (!mailTestForm.recipientEmail) {
    notify('請填寫收件人 Email');
    return;
  }

  isSendingMailTest.value = true;
  mailTestResult.value = null;
  try {
    const payload = await api('/mail-tests', {
      method: 'POST',
      body: JSON.stringify(mailTestForm)
    });
    mailTestResult.value = payload;
    notify('測試信已送出');
  } catch (error) {
    mailTestResult.value = {
      status: 'failed',
      error: error.message || '測試信寄送失敗'
    };
    notify(error.message || '測試信寄送失敗');
  } finally {
    isSendingMailTest.value = false;
  }
}

function lunarLabel(holiday) {
  if (!holiday.lunarMonth || !holiday.lunarDay) {
    return holiday.note || '-';
  }

  const label = `農曆 ${holiday.lunarMonth} 月 ${holiday.lunarDay} 日`;
  return holiday.note ? `${label}，${holiday.note}` : label;
}

async function loginUser() {
  const payload = await api('/login', {
    method: 'POST',
    body: JSON.stringify(login)
  });
  setToken(payload.token);
  user.value = payload.user;
  await loadAll();
  notify('登入成功');
}

async function loadAll() {
  const [dashboard, stats, holidayPayload] = await Promise.all([
    api('/dashboard').catch(async () => {
    const [leaveRequests, summary] = await Promise.all([
      api('/leave-requests'),
      api('/employees/leave-summary')
    ]);
    return { leaveBalances: [], requests: leaveRequests.requests, employees: summary.employees };
    }),
    api('/dashboard/monthly-leave-stats').catch(() => ({ year: new Date().getFullYear(), months: [], leaveTypes: [] })),
    api('/holidays').catch(() => ({ holidays: [] }))
  ]);

  balances.value = (dashboard.leaveBalances || []).map(normalizeBalance);
  syncRequestLeaveType();
  requests.value = dashboard.requests || [];
  monthlyStats.value = stats;
  holidays.value = holidayPayload.holidays || [];

  const summary = await api('/employees/leave-summary');
  employees.value = summary.employees || [];
}

async function logout() {
  await api('/logout', { method: 'POST', body: '{}' }).catch(() => {});
  setToken('');
  user.value = null;
  requests.value = [];
  employees.value = [];
  holidays.value = [];
  monthlyStats.value = { year: new Date().getFullYear(), months: [], leaveTypes: [] };
  mailTestResult.value = null;
  resetHolidayForm();
}

async function submitRequest() {
  if (isSubmittingRequest.value) return;
  if (!requestForm.type) {
    notify('請先選擇假別');
    return;
  }
  if (!requestForm.start || !requestForm.end || !requestForm.amount || !requestForm.delegate || !requestForm.reason) {
    notify('請完整填寫請假申請欄位');
    return;
  }
  if (!autoApprovalPath.value.length) {
    notify('尚未設定簽核主管，請聯絡管理員');
    return;
  }
  if (invalidApprovalNames.value.length) {
    notify(`簽核主管沒有簽核權限：${invalidApprovalNames.value.join('、')}`);
    return;
  }
  if (!selectedDateDays.value) {
    notify('此日期區間沒有可扣假工作日');
    return;
  }
  if (selectedRequiresAttachment.value && !requestForm.attachments.length) {
    notify('此假別需上傳佐證文件');
    return;
  }
  if (!isRequestAmountMatchedToDates.value) {
    notify(selectedRequestUnit.value === 'day'
      ? `扣假工作日共 ${selectedDateDays.value} 天，請假天數也需填 ${selectedDateDays.value} 天`
      : `扣假工作日共 ${selectedDateDays.value} 天，請假時數需介於 ${selectedDateMinHours.value} 到 ${selectedDateRangeHours.value} 小時`);
    return;
  }
  const overlapMessage = overlapConflictMessage();
  if (overlapMessage) {
    notify(overlapMessage);
    return;
  }

  if (requestedHours.value > selectedLeaveAvailableHours.value) {
    notify(`${requestForm.type} 剩餘 ${formatOneDecimal(selectedLeaveAvailableHours.value)} 小時，請調整請假時數`);
    return;
  }

  isSubmittingRequest.value = true;
  try {
    const formData = new FormData();
    formData.append('type', requestForm.type);
    formData.append('start', requestForm.start);
    formData.append('end', requestForm.end);
    formData.append('hours', requestedHours.value);
    formData.append('delegate', requestForm.delegate);
    formData.append('reason', requestForm.reason);
    requestForm.attachments.forEach((file) => formData.append('attachments[]', file));

    const payload = await api('/leave-requests', {
      method: 'POST',
      body: formData
    });
    requests.value = [payload, ...requests.value];
    Object.assign(requestForm, {
      type: '',
      start: '',
      end: '',
      amount: '',
      delegate: '',
      reason: '',
      attachments: []
    });
    notify(payload.mailNotification?.status === 'sent' ? '請假申請已送出，已通知主管' : '請假申請已送出');
    await loadAll();
    activeView.value = 'dashboard';
  } finally {
    isSubmittingRequest.value = false;
  }
}

async function decide(request, action) {
  const payload = await api(`/leave-requests/${request.id}`, {
    method: 'PATCH',
    body: JSON.stringify({ action })
  });
  requests.value = requests.value.map((item) => item.id === payload.id ? payload : item);
  await loadAll();
  notify(action === 'approve' ? '已核准申請' : '已退回申請');
}

async function saveEmployee(row) {
  const payload = {};
  editableColumns.value.forEach((column) => {
    payload[column] = numberColumns.has(column) ? Number(row[column]) : row[column];
  });

  try {
    const result = await api(`/employees/${encodeURIComponent(row.employee_name)}/leave-summary`, {
      method: 'PATCH',
      body: JSON.stringify(payload)
    });
    employees.value = result.employees;
    editingEmployee.value = '';
    notify('員工資料已儲存');
  } catch (error) {
    notify(error.message || '員工資料儲存失敗');
  }
}

async function exportExcel() {
  await download('/exports/leave-summary.xlsx', 'leave-summary.xlsx');
}

onMounted(async () => {
  if (!getToken()) return;
  try {
    const payload = await api('/me');
    user.value = payload.user;
    await loadAll();
  } catch {
    setToken('');
  }
});

onBeforeUnmount(() => {
  closeAttachmentPreview();
});
</script>

<template>
  <main>
    <section v-if="!user" class="login-screen">
      <form class="login-panel" @submit.prevent="loginUser">
        <h1>請假簽核系統</h1>
        <input v-model="login.username" placeholder="帳號" />
        <input v-model="login.password" type="password" placeholder="密碼" />
        <button type="submit">登入</button>
        <section class="test-accounts" aria-label="測試帳號">
          <h2>測試帳號</h2>
          <button v-for="account in testAccounts" :key="account.username" type="button" @click="fillTestAccount(account)">
            <span>{{ account.name }}</span>
            <small>{{ account.username }} / {{ account.password }} · {{ account.role }}</small>
          </button>
        </section>
      </form>
    </section>

    <template v-else>
      <aside>
        <h1>精遠線上請假系統</h1>
        <button v-for="view in visibleViews" :key="view.id" :class="{ active: activeView === view.id }" @click="activeView = view.id">
          {{ view.label }}
        </button>
        <footer>
          <strong>{{ user.name }}</strong>
          <span>{{ user.role }}</span>
          <button @click="logout">登出</button>
        </footer>
      </aside>

      <section class="content">
        <div v-if="activeView === 'dashboard'" class="view">
          <h2>{{ dashboardTitle }}</h2>
          <div class="metrics">
            <article><span>待簽核</span><strong>{{ pendingRequests.length }}</strong></article>
            <article><span>已使用時數</span><strong>{{ usedHoursLabel }}</strong></article>
            <article><span>可用時數</span><strong>{{ availableHoursLabel }}</strong></article>
          </div>
          <table>
            <thead><tr><th>單號</th><th>申請人</th><th>假別</th><th>請假日時段</th><th>時數</th><th>請假原因</th><th>簽核流程</th><th>狀態</th><th v-if="canManage">簽核</th></tr></thead>
            <tbody>
              <tr v-for="request in requests" :key="request.id">
                <td>{{ request.id }}</td><td>{{ request.employee }}</td><td>{{ request.type }}</td><td>{{ request.start }} - {{ request.end }}</td><td>{{ formatOneDecimal(request.hours) }}</td><td class="reason-cell">{{ request.reason }}</td><td class="reason-cell">{{ request.approvalPath?.join(' → ') || request.approver }}</td><td><span class="status-badge" :class="statusClass(request.status)">{{ request.status }}</span></td>
                <td v-if="canManage">
                  <div class="table-actions">
                    <template v-if="canDecideRequest(request)">
                      <button type="button" @click="decide(request, 'approve')">核准</button>
                      <button type="button" class="danger" @click="decide(request, 'reject')">退回</button>
                    </template>
                    <template v-if="request.attachments?.length">
                      <button type="button" @click="previewAttachment(request.attachments[0])">附件</button>
                    </template>
                    <span v-else class="muted">-</span>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-if="activeView === 'statistics'" class="view statistics-view">
          <div class="toolbar">
            <h2>{{ monthlyStats.year }} 每月請假統計圖</h2>
            <button type="button" @click="loadAll">重新整理</button>
          </div>

          <div class="metrics">
            <article><span>核准時數</span><strong>{{ formatOneDecimal(totalApprovedHours) }}</strong></article>
            <article><span>待審時數</span><strong>{{ formatOneDecimal(totalPendingHours) }}</strong></article>
            <article><span>申請件數</span><strong>{{ totalRequestCount }}</strong></article>
          </div>

          <section class="monthly-chart" aria-label="每月核准請假時數">
            <article v-for="month in monthlyStatRows" :key="month.month" class="monthly-chart-row">
              <span class="month-label">{{ month.label }}</span>
              <div class="bar-track">
                <div class="bar-fill" :style="{ width: `${monthlyBarWidth(month)}%` }"></div>
              </div>
              <strong>{{ formatOneDecimal(month.approvedHours) }} 小時</strong>
              <small>{{ month.requestCount }} 件 / 待審 {{ formatOneDecimal(month.pendingHours) }} 小時</small>
            </article>
          </section>

          <div class="statistics-grid">
            <section>
              <h3>最高月份</h3>
              <p v-if="busiestMonth">
                {{ busiestMonth.label }}，核准 {{ formatOneDecimal(busiestMonth.approvedHours) }} 小時，共 {{ busiestMonth.requestCount }} 件。
              </p>
              <p v-else class="muted">目前沒有請假資料。</p>
            </section>

            <section>
              <h3>假別排行</h3>
              <table>
                <thead><tr><th>假別</th><th>核准時數</th><th>待審時數</th><th>件數</th></tr></thead>
                <tbody>
                  <tr v-for="type in topLeaveTypes" :key="type.type">
                    <td>{{ type.type }}</td>
                    <td>{{ formatOneDecimal(type.approvedHours) }}</td>
                    <td>{{ formatOneDecimal(type.pendingHours) }}</td>
                    <td>{{ type.requestCount }}</td>
                  </tr>
                  <tr v-if="!topLeaveTypes.length">
                    <td class="empty-row" colspan="4">目前沒有請假資料</td>
                  </tr>
                </tbody>
              </table>
            </section>
          </div>
        </div>

        <form v-if="activeView === 'request'" class="view form-grid" @submit.prevent="submitRequest">
          <h2>請假申請</h2>
          <section class="request-balance-section full" aria-label="各假別剩餘天數">
            <h3 class="section-label first-section-label">{{ leaveBalanceLabel }}</h3>
            <div class="leave-balance-grid">
              <article v-for="balance in leaveBalanceRows" :key="balance.type">
                <span>{{ balance.type }}</span>
                <strong>{{ balance.usedHours }} / {{ balance.availableHours }} 小時</strong>
                <small>{{ balance.usedDays }} / {{ balance.availableDays }} 天</small>
              </article>
            </div>
          </section>
          <label class="request-primary-field">假別<select v-model="requestForm.type" required><option value="">請選擇假別</option><option v-for="type in availableRequestLeaveTypes" :key="type">{{ type }}</option><option v-if="!availableRequestLeaveTypes.length" value="">無可申請假別</option></select></label>
          <label class="request-primary-field">開始日期<input v-model="requestForm.start" type="date" required /></label>
          <label class="request-primary-field">結束日期<input v-model="requestForm.end" type="date" required /></label>
          <label>{{ selectedRequestUnitLabel }}<input v-model.number="requestForm.amount" type="number" :min="selectedRequestMinAmount" :max="selectedRequestMaxAmount" :step="selectedRequestStep" required /></label>
          <label>代理人<select v-model="requestForm.delegate" required><option value="">請選擇代理人</option><option v-for="name in delegateOptions" :key="name">{{ name }}</option></select></label>
          <div class="approval-route">
            <span>簽核流程</span>
            <strong v-if="autoApprovalPath.length">{{ autoApprovalPath.join(' → ') }}</strong>
            <strong v-else>尚未設定</strong>
          </div>
          <label class="full">原因<textarea v-model="requestForm.reason" required></textarea></label>
          <p class="form-note full">目前可請 {{ formatOneDecimal(selectedRequestAvailableAmount) }} {{ selectedRequestUnit === 'day' ? '天' : '小時' }}（{{ formatOneDecimal(selectedLeaveAvailableHours) }} 小時）</p>
          <p v-if="selectedDateDays" class="form-note full">
            目前扣假工作日共 {{ selectedDateDays }} 天，可對應 {{ selectedDateRangeHours }} 小時
          </p>
          <p v-if="!isRequestAmountMatchedToDates" class="form-warning full">
            {{ selectedRequestUnit === 'day' ? `此區間需申請 ${selectedDateDays} 個工作日` : `此區間需申請 ${selectedDateMinHours} 到 ${selectedDateRangeHours} 小時` }}
          </p>
          <label v-if="selectedRequiresAttachment" class="full attachment-field">
            佐證附件
            <input type="file" accept=".pdf,.jpg,.jpeg,.png" multiple @change="updateRequestAttachments" required />
            <small>此假別需上傳佐證文件，支援 PDF、JPG、PNG，最多 3 個檔案，每個 5MB。</small>
          </label>
          <button type="submit" :disabled="isSubmittingRequest || !availableRequestLeaveTypes.length || !isRequestFormComplete || requestedHours > selectedLeaveAvailableHours || !isRequestAmountMatchedToDates">
            {{ isSubmittingRequest ? '送出中...' : '送出申請' }}
          </button>
        </form>

        <div v-if="activeView === 'holidays' && canAdmin" class="view holidays-view">
          <div class="toolbar">
            <h2>國定假日</h2>
            <button type="button" @click="startNewHoliday('solar')">新增西元曆假日</button>
          </div>

          <section class="holiday-calendar-panel">
            <div class="holiday-calendar-toolbar">
              <h3>行事曆</h3>
              <label>年份
                <select v-model.number="holidayCalendarYear">
                  <option v-for="year in holidayYears" :key="year" :value="year">{{ year }}</option>
                </select>
              </label>
            </div>
            <div class="calendar-legend" aria-label="行事曆圖例">
              <span><i class="legend-weekend"></i>週六、週日</span>
              <span><i class="legend-original"></i>國定假日原始日期</span>
              <span><i class="legend-observed"></i>實際扣假日期</span>
            </div>
            <div class="holiday-calendar-grid">
              <section v-for="month in holidayCalendarMonths" :key="month.key" class="calendar-month">
                <h4>{{ month.label }}</h4>
                <div class="calendar-weekdays">
                  <span v-for="weekday in calendarWeekdays" :key="weekday">{{ weekday }}</span>
                </div>
                <div class="calendar-days">
                  <div
                    v-for="(cell, index) in month.cells"
                    :key="cell?.dateKey || `${month.key}-empty-${index}`"
                    class="calendar-day"
                    :class="calendarCellClasses(cell)"
                    :title="calendarCellTitle(cell)"
                  >
                    <template v-if="cell">
                      <strong>{{ cell.day }}</strong>
                      <small v-if="cell.originalHolidays.length">{{ cell.originalHolidays.map((holiday) => holiday.name).join('、') }}</small>
                      <small v-else-if="cell.isObservedOnly">補假</small>
                    </template>
                  </div>
                </div>
              </section>
            </div>
          </section>

          <div class="holiday-sections">
            <section class="holiday-section">
              <div class="holiday-section-header">
                <h3>
                  <span class="section-title-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false">
                      <rect x="4" y="5" width="16" height="15" rx="2"></rect>
                      <path d="M8 3v4M16 3v4M4 10h16"></path>
                    </svg>
                  </span>
                  西元曆假
                </h3>
                <button type="button" @click="startNewHoliday('solar')">新增</button>
              </div>
              <form v-if="holidayForm.type === 'solar'" class="holiday-form holiday-form-aligned" @submit.prevent="saveHoliday('solar')">
                <label class="holiday-date-field">西元日期<input v-model="holidayForm.date" type="date" required /></label>
                <label class="holiday-name-field">假日名稱<input v-model="holidayForm.name" required placeholder="例：元旦" /></label>
                <span class="holiday-lunar-field muted">-</span>
                <span class="holiday-lunar-field muted">-</span>
                <label class="holiday-note-field">備註<input v-model="holidayForm.note" placeholder="例：國定假日" /></label>
                <label class="checkbox-field holiday-active-field">
                  <input v-model="holidayForm.isActive" type="checkbox" />
                  <span>啟用</span>
                </label>
                <div class="holiday-actions holiday-action-field">
                  <button type="submit">{{ editingHoliday ? '儲存' : '新增' }}</button>
                  <button v-if="editingHoliday" type="button" @click="resetHolidayForm">取消</button>
                </div>
              </form>
              <div class="table-wrap">
                <table>
                  <colgroup>
                    <col class="holiday-col-date" />
                    <col class="holiday-col-observed" />
                    <col class="holiday-col-name" />
                    <col class="holiday-col-status" />
                    <col class="holiday-col-note" />
                    <col class="holiday-col-actions" />
                  </colgroup>
                  <thead><tr><th>原始日期</th><th>實際扣假日期</th><th>假日名稱</th><th>狀態</th><th>備註</th><th>操作</th></tr></thead>
                  <tbody>
                    <tr v-for="holiday in solarHolidays" :key="holiday.id">
                      <td>{{ holiday.date }}</td>
                      <td>{{ observedDateFor(holiday.date) }}</td>
                      <td>{{ holiday.name }}</td>
                      <td><span class="status-badge" :class="holiday.isActive ? 'status-approved' : 'status-default'">{{ holiday.isActive ? '啟用' : '停用' }}</span></td>
                      <td>{{ holiday.note || '-' }}</td>
                      <td>
                        <div class="table-actions">
                          <button type="button" @click="editHoliday(holiday)">編輯</button>
                          <button type="button" class="danger" @click="deleteHoliday(holiday)">刪除</button>
                        </div>
                      </td>
                    </tr>
                    <tr v-if="!solarHolidays.length">
                      <td class="empty-row" colspan="6">目前沒有西元曆假日資料</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </section>

            <section class="holiday-section">
              <div class="holiday-section-header">
                <h3>
                  <span class="section-title-icon firecracker-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false">
                      <rect class="firecracker-tag" x="3.2" y="1.8" width="7" height="7" transform="rotate(-18 6.7 5.3)"></rect>
                      <path class="firecracker-tag-mark" d="M5.1 5.1h3.1M6.7 3.5v3.6M5.5 6.5h2.4"></path>
                      <path class="firecracker-string" d="M9 8.1c2.9.7 5.5 2.3 7.6 4.6"></path>
                      <rect class="firecracker-body" x="9.2" y="8.1" width="3.4" height="7.3" rx=".8" transform="rotate(-32 10.9 11.75)"></rect>
                      <rect class="firecracker-body" x="13.3" y="9.6" width="3.4" height="7.3" rx=".8" transform="rotate(-8 15 13.25)"></rect>
                      <rect class="firecracker-body" x="7.4" y="13.2" width="3.4" height="7.3" rx=".8" transform="rotate(17 9.1 16.85)"></rect>
                      <rect class="firecracker-body" x="12.1" y="14.4" width="3.4" height="7.3" rx=".8" transform="rotate(30 13.8 18.05)"></rect>
                      <rect class="firecracker-body" x="17" y="12.6" width="3.4" height="7.3" rx=".8" transform="rotate(43 18.7 16.25)"></rect>
                    </svg>
                  </span>
                  農曆節慶
                </h3>
                <button type="button" @click="startNewHoliday('lunar')">新增</button>
              </div>
              <form v-if="holidayForm.type === 'lunar'" class="holiday-form holiday-form-aligned" @submit.prevent="saveHoliday('lunar')">
                <label class="holiday-date-field">西元日期<input v-model="holidayForm.date" type="date" required /></label>
                <label class="holiday-name-field">節慶名稱<input v-model="holidayForm.name" required placeholder="例：春節" /></label>
                <label class="holiday-lunar-field">農曆月<input v-model.number="holidayForm.lunarMonth" type="number" min="1" max="12" required /></label>
                <label class="holiday-lunar-field">農曆日<input v-model.number="holidayForm.lunarDay" type="number" min="1" max="30" required /></label>
                <label class="holiday-note-field">備註<input v-model="holidayForm.note" placeholder="例：除夕、初一、補假" /></label>
                <label class="checkbox-field holiday-active-field">
                  <input v-model="holidayForm.isActive" type="checkbox" />
                  <span>啟用</span>
                </label>
                <div class="holiday-actions holiday-action-field">
                  <button type="submit">{{ editingHoliday ? '儲存' : '新增' }}</button>
                  <button v-if="editingHoliday" type="button" @click="resetHolidayForm">取消</button>
                </div>
              </form>
              <div class="table-wrap">
                <table>
                  <colgroup>
                    <col class="holiday-col-date" />
                    <col class="holiday-col-observed" />
                    <col class="holiday-col-name" />
                    <col class="holiday-col-status" />
                    <col class="holiday-col-note" />
                    <col class="holiday-col-actions" />
                  </colgroup>
                  <thead><tr><th>西元日期</th><th>實際扣假日期</th><th>節慶名稱</th><th>狀態</th><th>農曆/備註</th><th>操作</th></tr></thead>
                  <tbody>
                    <tr v-for="holiday in lunarFestivalHolidays" :key="holiday.id">
                      <td>{{ holiday.date }}</td>
                      <td>{{ observedDateFor(holiday.date) }}</td>
                      <td>{{ holiday.name }}</td>
                      <td><span class="status-badge" :class="holiday.isActive ? 'status-approved' : 'status-default'">{{ holiday.isActive ? '啟用' : '停用' }}</span></td>
                      <td>{{ lunarLabel(holiday) }}</td>
                      <td>
                        <div class="table-actions">
                          <button type="button" @click="editHoliday(holiday)">編輯</button>
                          <button type="button" class="danger" @click="deleteHoliday(holiday)">刪除</button>
                        </div>
                      </td>
                    </tr>
                    <tr v-if="!lunarFestivalHolidays.length">
                      <td class="empty-row" colspan="6">目前沒有農曆節慶資料</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </section>
          </div>
        </div>

        <div v-if="activeView === 'mail-test' && canAdmin" class="view mail-test-view">
          <div class="toolbar">
            <h2>寄信測試</h2>
          </div>

          <form class="mail-test-form" @submit.prevent="sendMailTest">
            <label>收件人 Email<input v-model="mailTestForm.recipientEmail" type="email" required placeholder="name@example.com" /></label>
            <label>主旨<input v-model="mailTestForm.subject" required /></label>
            <label class="full">內容<textarea v-model="mailTestForm.message" required></textarea></label>
            <button type="submit" :disabled="isSendingMailTest">{{ isSendingMailTest ? '寄送中...' : '寄送測試信' }}</button>
          </form>

          <section v-if="mailTestResult" class="mail-test-result" :class="mailTestResult.status === 'sent' ? 'mail-test-success' : 'mail-test-failed'">
            <strong>{{ mailTestResult.status === 'sent' ? '測試信寄送成功' : '測試信寄送失敗' }}</strong>
            <p v-if="mailTestResult.recipientEmail">收件人：{{ mailTestResult.recipientEmail }}</p>
            <p v-if="mailTestResult.createdAt">時間：{{ mailTestResult.createdAt }}</p>
            <p v-if="mailTestResult.error">{{ mailTestResult.error }}</p>
          </section>
        </div>

        <div v-if="activeView === 'database' && canAdmin" class="view">
          <div class="toolbar">
            <h2>員工假別資料</h2>
            <button @click="exportExcel">匯出 Excel</button>
          </div>

          <div class="table-wrap">
            <table>
              <thead><tr><th v-for="column in databaseColumns" :key="column">{{ column }}</th><th>action</th></tr></thead>
              <tbody>
                <tr v-for="row in employees" :key="row.employee_name">
                  <td v-for="column in databaseColumns" :key="column">
                    <input v-if="editingEmployee === row.employee_name && editableColumns.includes(column)" v-model="row[column]" :type="column === 'hire_date' ? 'date' : numberColumns.has(column) ? 'number' : 'text'" min="0" :step="halfHourLeaveColumns.has(column) ? 0.5 : 1" />
                    <span v-else>{{ numberColumns.has(column) ? formatOneDecimal(row[column]) : row[column] }}</span>
                  </td>
                  <td>
                    <button v-if="editingEmployee !== row.employee_name" @click="editingEmployee = row.employee_name">編輯</button>
                    <template v-else>
                      <button @click="saveEmployee(row)">儲存</button>
                      <button @click="editingEmployee = ''">取消</button>
                    </template>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <section class="approval-debug-section">
            <h3>leave_request_approvals</h3>
            <div class="table-wrap">
              <table>
                <thead><tr><th>request_no</th><th>employee</th><th>leave_type</th><th>current_approval_step</th><th>leave_request_approvals</th></tr></thead>
                <tbody>
                  <tr v-for="row in approvalDebugRows" :key="row.request_no">
                    <td>{{ row.request_no }}</td>
                    <td>{{ row.employee }}</td>
                    <td>{{ row.leave_type }}</td>
                    <td>{{ row.current_approval_step }}</td>
                    <td class="approval-cell">{{ row.leave_request_approvals }}</td>
                  </tr>
                  <tr v-if="!approvalDebugRows.length">
                    <td class="empty-row" colspan="5">No leave_request_approvals</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </section>
        </div>
      </section>
    </template>
    <div v-if="attachmentPreview.isOpen" class="preview-backdrop" @click.self="closeAttachmentPreview">
      <section class="preview-dialog">
        <header>
          <strong>{{ attachmentPreview.name }}</strong>
          <button type="button" @click="closeAttachmentPreview">關閉</button>
        </header>
        <img v-if="attachmentPreview.mimeType.startsWith('image/')" :src="attachmentPreview.url" :alt="attachmentPreview.name" />
        <iframe v-else-if="attachmentPreview.mimeType === 'application/pdf'" :src="attachmentPreview.url" title="佐證附件預覽"></iframe>
        <p v-else>此檔案格式無法直接預覽，請使用下載查看。</p>
      </section>
    </div>
    <div v-if="toast" class="toast">{{ toast }}</div>
  </main>
</template>

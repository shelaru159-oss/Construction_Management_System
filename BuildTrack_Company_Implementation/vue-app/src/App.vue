<script setup>
import { computed, onMounted, ref, watch } from 'vue'

const activePage = ref('Dashboard')
const pages = ['Dashboard', 'Projects', 'Approvals', 'Schedule & DPR', 'BOQ & Budget', 'Procurement', 'Stores & Stock', 'Labour & Equipment', 'Contractors', 'Billing & Payments', 'Quality & Safety', 'Documents', 'Reports']
const selectedProject = ref(null)
const projectDialog = ref(null)
const deleteDialog = ref(null)
const editingProjectId = ref(null)
const projectToDelete = ref(null)
const projectError = ref('')
const planImageError = ref('')
const planImageData = ref('')
const planImageName = ref('')
const isReadingPlanImage = ref(false)
const notice = ref('')
const projectForm = ref(emptyProjectForm())

function emptyProjectForm() {
  return { name: '', code: '', client: '', clientPhone: '', address: '', startDate: '', endDate: '', budget: '' }
}

function loadProjects() {
  try {
    const savedProjects = JSON.parse(localStorage.getItem('buildtrack.projects') || '[]')
    return Array.isArray(savedProjects) ? savedProjects : []
  } catch {
    return []
  }
}

const projects = ref(loadProjects())
const totalInitialBudget = computed(() => projects.value.reduce((sum, project) => sum + (Number(project.budget) || 0), 0))
const activeProjects = computed(() => projects.value.filter((project) => project.status === 'active').length)
const onHoldProjects = computed(() => projects.value.filter((project) => project.status === 'on_hold').length)
const completedProjects = computed(() => projects.value.filter((project) => project.status === 'completed').length)
const pendingApprovalCount = computed(() => approvals.value.filter(a => ['submitted', 'draft'].includes(a.state)).length)

watch(projects, (value) => {
  try {
    localStorage.setItem('buildtrack.projects', JSON.stringify(value))
  } catch {
    notice.value = 'Changes are available for this session, but browser storage is full or unavailable.'
  }
}, { deep: true })

function selectPage(page) {
  activePage.value = page
  selectedProject.value = null
  notice.value = ''
  if (page === 'Schedule & DPR' && projects.value.length) {
    scheduleProjectId.value = scheduleProjectId.value || projects.value[0].id
    dprForm.value.projectId = dprForm.value.projectId || projects.value[0].id
    loadScheduleData(scheduleProjectId.value)
  }
}

function openProject(project) {
  selectedProject.value = project
  activePage.value = 'Project Overview'
  notice.value = ''
}

function openProjectDialog(project = null) {
  editingProjectId.value = project?.id ?? null
  projectForm.value = project
    ? {
        name: project.name,
        code: project.code,
        client: project.client || '',
        clientPhone: project.clientPhone || '',
        address: project.address || '',
        startDate: project.startDate || '',
        endDate: project.endDate || '',
        budget: project.budget ?? '',
      }
    : emptyProjectForm()
  projectError.value = ''
  planImageError.value = ''
  planImageData.value = project?.planImage || ''
  planImageName.value = project?.planImageName || ''
  projectDialog.value?.showModal()
}

async function readPlanPng(file) {
  if (file.type !== 'image/png' || !file.name.toLowerCase().endsWith('.png')) {
    throw new Error('Please choose a PNG image.')
  }
  if (file.size > 750 * 1024) {
    throw new Error('PNG must be 750 KB or smaller for browser demo storage.')
  }

  const signature = new Uint8Array(await file.slice(0, 8).arrayBuffer())
  const pngSignature = [137, 80, 78, 71, 13, 10, 26, 10]
  if (!pngSignature.every((byte, index) => signature[index] === byte)) {
    throw new Error('This file is not a valid PNG image.')
  }

  return new Promise((resolve, reject) => {
    const reader = new FileReader()
    reader.onload = () => typeof reader.result === 'string'
      ? resolve(reader.result)
      : reject(new Error('Could not read the selected image.'))
    reader.onerror = () => reject(new Error('Could not read the selected image.'))
    reader.readAsDataURL(file)
  })
}

async function handlePlanImageSelection(event) {
  const file = event.target.files?.[0]
  planImageError.value = ''
  if (!file) return

  const previousImage = planImageData.value
  const previousImageName = planImageName.value
  isReadingPlanImage.value = true
  try {
    planImageData.value = await readPlanPng(file)
    planImageName.value = file.name
  } catch (error) {
    planImageData.value = previousImage
    planImageName.value = previousImageName
    planImageError.value = error.message
  } finally {
    isReadingPlanImage.value = false
    event.target.value = ''
  }
}

async function updateProjectPlanImage(event) {
  const file = event.target.files?.[0]
  planImageError.value = ''
  if (!file || !selectedProject.value) return

  isReadingPlanImage.value = true
  try {
    const imageData = await readPlanPng(file)
    const project = projects.value.find((item) => item.id === selectedProject.value.id)
    if (!project) throw new Error('Project could not be found.')
    project.planImage = imageData
    project.planImageName = file.name
    if (apiEnabled.value) {
      const saved = await apiRequest(`/projects/${project.id}`, {
        method: 'PUT',
        headers: { 'content-type': 'application/json' },
        body: JSON.stringify(project),
      })
      selectedProject.value = normalizeApiProject(saved)
    } else {
      selectedProject.value = project
    }
    notice.value = 'Project plan image saved successfully.'
  } catch (error) {
    planImageError.value = error.message
  } finally {
    isReadingPlanImage.value = false
    event.target.value = ''
  }
}

async function saveProject() {
  projectError.value = ''
  const form = projectForm.value
  const name = form.name.trim()
  const code = form.code.trim()
  const normalizedCode = code.toLocaleLowerCase()
  const currentProjectId = editingProjectId.value

  if (!name || !code) {
    projectError.value = 'Project name and project code are required.'
    return
  }
  if (projects.value.some((project) => project.id !== currentProjectId && String(project.code).toLocaleLowerCase() === normalizedCode)) {
    projectError.value = 'A project with this code already exists. Enter a unique code.'
    return
  }
  if (form.startDate && form.endDate && form.endDate < form.startDate) {
    projectError.value = 'The end date must be on or after the start date.'
    return
  }

  const projectData = {
    name,
    code,
    client: form.client.trim(),
    clientPhone: form.clientPhone.trim(),
    address: form.address.trim(),
    startDate: form.startDate,
    endDate: form.endDate,
    budget: Number(form.budget || 0),
    planImage: planImageData.value,
    planImageName: planImageName.value,
  }

  try {
    if (apiEnabled.value) {
      if (currentProjectId) {
        const saved = await apiRequest(`/projects/${currentProjectId}`, {
          method: 'PUT',
          headers: { 'content-type': 'application/json' },
          body: JSON.stringify(projectData),
        })
        const updatedProject = normalizeApiProject(saved)
        const projectIndex = projects.value.findIndex((project) => project.id === currentProjectId)
        if (projectIndex >= 0) projects.value.splice(projectIndex, 1, updatedProject)
        selectedProject.value = updatedProject
        notice.value = 'Project updated successfully.'
      } else {
        const saved = await apiRequest('/projects', {
          method: 'POST',
          headers: { 'content-type': 'application/json' },
          body: JSON.stringify(projectData),
        })
        projects.value.unshift(normalizeApiProject(saved))
        notice.value = 'Project created successfully.'
      }
    } else if (currentProjectId) {
      const projectIndex = projects.value.findIndex((project) => project.id === currentProjectId)
      if (projectIndex < 0) throw new Error('Project could not be found.')
      const updatedProject = { ...projects.value[projectIndex], ...projectData }
      projects.value.splice(projectIndex, 1, updatedProject)
      selectedProject.value = updatedProject
      notice.value = 'Project updated successfully in this browser.'
    } else {
      projects.value.unshift({ id: globalThis.crypto?.randomUUID?.() ?? `project-${Date.now()}`, ...projectData, status: 'planned' })
      notice.value = 'Project created successfully in this browser.'
    }

    activePage.value = currentProjectId ? 'Project Overview' : 'Projects'
    projectDialog.value?.close()
  } catch (error) {
    projectError.value = error.message || 'Project could not be saved.'
  }
}

function requestProjectDelete(project) {
  projectToDelete.value = project
  deleteDialog.value?.showModal()
}

function cancelProjectDelete() {
  deleteDialog.value?.close()
  projectToDelete.value = null
}

async function deleteProject() {
  if (!projectToDelete.value) return
  const projectName = projectToDelete.value.name
  try {
    if (apiEnabled.value) {
      await apiRequest(`/projects/${projectToDelete.value.id}`, { method: 'DELETE' })
    }
    projects.value = projects.value.filter((project) => project.id !== projectToDelete.value.id)
    selectedProject.value = null
    projectToDelete.value = null
    deleteDialog.value?.close()
    activePage.value = 'Projects'
    notice.value = `${projectName} was deleted successfully.`
  } catch (error) {
    notice.value = error.message || 'Project could not be deleted.'
  }
}

const apiToken = ref('')
const apiEnabled = ref(false)
const approvals = ref([])
const apiUser = ref(null)
const selectedDemoAccount = ref('admin')

async function apiRequest(path, options = {}) {
  const headers = { ...(options.headers || {}), ...(apiToken.value ? { authorization: `Bearer ${apiToken.value}` } : {}) }
  const response = await fetch(`/api/v1${path}`, { ...options, headers })
  const body = response.status === 204 ? null : await response.json().catch(() => null)
  if (!response.ok) throw new Error(body?.error?.message || `API request failed (${response.status})`)
  return body
}

async function connectApi() {
  try {
    const login = await fetch('/api/v1/auth/login', {
      method: 'POST',
      headers: { 'content-type': 'application/json' },
      body: JSON.stringify({ email: 'admin@buildtrack.local', password: 'Admin@123' }),
    })
    if (!login.ok) return
    const session = await login.json()
    apiToken.value = session.token
    apiUser.value = session.user
    apiEnabled.value = true
    const projectPage = await apiRequest('/projects?page=1&pageSize=100')
    if (Array.isArray(projectPage?.data)) projects.value = projectPage.data.map(normalizeApiProject)
  } catch {
    apiEnabled.value = false
  }
}

function normalizeApiProject(project) {
  return {
    id: project.id,
    name: project.name,
    code: project.code,
    client: project.client || '',
    clientPhone: project.client_phone || project.clientPhone || '',
    address: project.address || '',
    startDate: project.start_date || project.startDate || '',
    endDate: project.end_date || project.endDate || '',
    budget: Number(project.budget || 0),
    planImage: project.plan_image || project.planImage || '',
    planImageName: project.plan_image_name || project.planImageName || '',
    status: project.status || 'planned',
  }
}

const scheduleTasks = ref([])
const dprs = ref([])
const scheduleProjectId = ref(null)
const scheduleError = ref('')
const scheduleForm = ref({ code: '', name: '', plannedStart: '', plannedEnd: '', ownerName: '', progressPercent: 0 })
const dprForm = ref({ projectId: null, workDate: '', shift: 'day', weather: '', activities: '', completedQuantity: 0, remarks: '', submit: true })

async function loadScheduleData(projectId = scheduleProjectId.value) {
  if (!apiEnabled.value || !projectId) return
  try {
    const [tasks, reports] = await Promise.all([
      apiRequest(`/schedule/tasks?projectId=${projectId}`),
      apiRequest(`/dprs?projectId=${projectId}`),
    ])
    scheduleTasks.value = tasks.data || []
    dprs.value = reports.data || []
  } catch (error) {
    scheduleError.value = error.message
  }
}

async function createScheduleTask() {
  scheduleError.value = ''
  if (!scheduleProjectId.value) {
    scheduleError.value = 'Select a project first.'
    return
  }
  try {
    await apiRequest('/schedule/tasks', {
      method: 'POST',
      headers: { 'content-type': 'application/json' },
      body: JSON.stringify({ ...scheduleForm.value, projectId: scheduleProjectId.value }),
    })
    scheduleForm.value = { code: '', name: '', plannedStart: '', plannedEnd: '', ownerName: '', progressPercent: 0 }
    await loadScheduleData()
  } catch (error) {
    scheduleError.value = error.message
  }
}

async function createDpr() {
  scheduleError.value = ''
  if (!dprForm.value.projectId) {
    scheduleError.value = 'Select a project first.'
    return
  }
  try {
    await apiRequest('/dprs', {
      method: 'POST',
      headers: { 'content-type': 'application/json' },
      body: JSON.stringify({ ...dprForm.value, idempotencyKey: `dpr-${dprForm.value.projectId}-${dprForm.value.workDate}-${dprForm.value.shift}` }),
    })
    dprForm.value = { projectId: dprForm.value.projectId, workDate: '', shift: 'day', weather: '', activities: '', completedQuantity: 0, remarks: '', submit: true }
    await loadScheduleData(dprForm.value.projectId)
  } catch (error) {
    scheduleError.value = error.message
  }
}

async function reviewDpr(dpr, decision) {
  scheduleError.value = ''
  try {
    const comments = decision === 'returned' ? window.prompt('Return comments') : null
    if (decision === 'returned' && !comments) return
    await apiRequest(`/dprs/${dpr.id}/review`, {
      method: 'POST',
      headers: { 'content-type': 'application/json' },
      body: JSON.stringify({ decision, comments }),
    })
    await loadScheduleData(dprForm.value.projectId || scheduleProjectId.value)
  } catch (error) {
    scheduleError.value = error.message
  }
}

async function loadApprovals() {
  if (!apiEnabled.value) return
  try {
    const result = await apiRequest('/approvals')
    approvals.value = Array.isArray(result?.data) ? result.data : []
  } catch {
    approvals.value = []
  }
}

const approvalError = ref('')
const approvalForm = ref({ projectId: null, documentType: 'purchase_order', documentTitle: '', amount: '' })

async function createApproval() {
  approvalError.value = ''
  if (!approvalForm.value.projectId || !approvalForm.value.documentTitle.trim()) {
    approvalError.value = 'Select a project and enter a document title.'
    return
  }
  try {
    await apiRequest('/approvals', {
      method: 'POST',
      headers: { 'content-type': 'application/json' },
      body: JSON.stringify({
        projectId: Number(approvalForm.value.projectId),
        documentType: approvalForm.value.documentType,
        documentTitle: approvalForm.value.documentTitle.trim(),
        amount: Number(approvalForm.value.amount || 0),
      }),
    })
    approvalForm.value = { projectId: null, documentType: 'purchase_order', documentTitle: '', amount: '' }
    await loadApprovals()
  } catch (error) {
    approvalError.value = error.message
  }
}

async function performApprovalAction(approval, action) {
  approvalError.value = ''
  try {
    let reason = null
    if (action === 'reject') {
      reason = window.prompt('Reject reason')
      if (!reason) return
    }
    await apiRequest(`/approvals/${approval.id}/${action}`, {
      method: 'POST',
      headers: { 'content-type': 'application/json' },
      body: JSON.stringify({ reason }),
    })
    await loadApprovals()
  } catch (error) {
    approvalError.value = error.message
  }
}

onMounted(async () => {
  await connectApi()
  await loadApprovals()
})

async function switchDemoAccount(account) {
  selectedDemoAccount.value = account
  const credentials = account === 'requester'
    ? { email: 'requester@buildtrack.local', password: 'Requester@123' }
    : { email: 'admin@buildtrack.local', password: 'Admin@123' }
  try {
    const login = await fetch('/api/v1/auth/login', {
      method: 'POST',
      headers: { 'content-type': 'application/json' },
      body: JSON.stringify(credentials),
    })
    if (!login.ok) throw new Error('Demo account login failed')
    const session = await login.json()
    apiToken.value = session.token
    apiUser.value = session.user
    apiEnabled.value = true
    await loadApprovals()
    notice.value = `Switched to ${session.user.name}`
  } catch (error) {
    notice.value = error.message
  }
}

const boqDialog = ref(null)
const boqError = ref('')
const profileMenuOpen = ref(false)
const boqForm = ref({ projectId: null, itemCode: '', description: '', unit: '', quantity: '', rate: '' })

function loadBoqRecords() {
  try {
    const saved = JSON.parse(localStorage.getItem('buildtrack.boq') || '[]')
    return Array.isArray(saved) ? saved : []
  } catch {
    return []
  }
}

const boqRecords = ref(loadBoqRecords())
const boqTotal = computed(() => boqRecords.value.reduce((sum, record) => sum + (Number(record.amount) || 0), 0))

watch(boqRecords, (value) => {
  localStorage.setItem('buildtrack.boq', JSON.stringify(value))
}, { deep: true })

function openBoqDialog() {
  boqError.value = ''
  boqForm.value = {
    projectId: projects.value[0]?.id ?? null,
    itemCode: '',
    description: '',
    unit: '',
    quantity: '',
    rate: '',
  }
  boqDialog.value?.showModal()
}

function saveBoqRecord() {
  boqError.value = ''
  const form = boqForm.value
  if (!form.projectId || !form.itemCode.trim() || !form.description.trim()) {
    boqError.value = 'Select a project and enter an item code and description.'
    return
  }
  const quantity = Number(form.quantity || 0)
  const rate = Number(form.rate || 0)
  if (quantity < 0 || rate < 0) {
    boqError.value = 'Quantity and rate must be zero or greater.'
    return
  }
  const project = projects.value.find((item) => item.id === form.projectId)
  boqRecords.value.unshift({
    id: globalThis.crypto?.randomUUID?.() ?? `boq-${Date.now()}`,
    projectId: form.projectId,
    projectCode: project?.code || '',
    projectName: project?.name || '',
    itemCode: form.itemCode.trim(),
    description: form.description.trim(),
    unit: form.unit.trim(),
    quantity,
    rate,
    amount: quantity * rate,
  })
  boqDialog.value?.close()
  notice.value = 'BOQ / Budget record added successfully.'
}

const procurementDialog = ref(null)
const procurementError = ref('')
const procurementForm = ref({ projectId: null, poNumber: '', vendor: '', category: 'materials', description: '', amount: '', status: 'draft' })

function loadProcurementRecords() {
  try {
    const saved = JSON.parse(localStorage.getItem('buildtrack.procurement') || '[]')
    return Array.isArray(saved) ? saved : []
  } catch {
    return []
  }
}

const procurementRecords = ref(loadProcurementRecords())
const procurementTotal = computed(() => procurementRecords.value.reduce((sum, record) => sum + (Number(record.amount) || 0), 0))

watch(procurementRecords, (value) => {
  localStorage.setItem('buildtrack.procurement', JSON.stringify(value))
}, { deep: true })

function openProcurementDialog() {
  procurementError.value = ''
  procurementForm.value = {
    projectId: projects.value[0]?.id ?? null,
    poNumber: '',
    vendor: '',
    category: 'materials',
    description: '',
    amount: '',
    status: 'draft',
  }
  procurementDialog.value?.showModal()
}

function saveProcurementRecord() {
  procurementError.value = ''
  const form = procurementForm.value
  if (!form.projectId || !form.poNumber.trim() || !form.vendor.trim()) {
    procurementError.value = 'Select a project and enter a PO number and vendor.'
    return
  }
  const amount = Number(form.amount || 0)
  if (amount < 0) {
    procurementError.value = 'Amount must be zero or greater.'
    return
  }
  const project = projects.value.find((item) => item.id === form.projectId)
  procurementRecords.value.unshift({
    id: globalThis.crypto?.randomUUID?.() ?? `po-${Date.now()}`,
    projectId: form.projectId,
    projectCode: project?.code || '',
    projectName: project?.name || '',
    poNumber: form.poNumber.trim(),
    vendor: form.vendor.trim(),
    category: form.category,
    description: form.description.trim(),
    amount,
    status: form.status,
  })
  procurementDialog.value?.close()
  notice.value = 'Procurement record added successfully.'
}

const stockDialog = ref(null)
const stockError = ref('')
const stockForm = ref({ projectId: null, storeName: '', movementType: 'receipt', material: '', quantity: '', unit: 'bags', unitCost: '', reason: '' })

function loadStockRecords() {
  try {
    const saved = JSON.parse(localStorage.getItem('buildtrack.stock') || '[]')
    return Array.isArray(saved) ? saved : []
  } catch {
    return []
  }
}

const stockRecords = ref(loadStockRecords())
const stockReceiptQuantity = computed(() => stockRecords.value.filter(record => record.movementType === 'receipt').reduce((sum, record) => sum + Number(record.quantity || 0), 0))
const stockIssueQuantity = computed(() => stockRecords.value.filter(record => record.movementType === 'issue').reduce((sum, record) => sum + Number(record.quantity || 0), 0))

watch(stockRecords, (value) => {
  localStorage.setItem('buildtrack.stock', JSON.stringify(value))
}, { deep: true })

function openStockDialog() {
  stockError.value = ''
  stockForm.value = { projectId: projects.value[0]?.id ?? null, storeName: '', movementType: 'receipt', material: '', quantity: '', unit: 'bags', unitCost: '', reason: '' }
  stockDialog.value?.showModal()
}

async function saveStockRecord() {
  stockError.value = ''
  const form = stockForm.value
  if (!form.projectId || !form.storeName.trim() || !form.material.trim()) {
    stockError.value = 'Select a project and enter both store name and material name.'
    return
  }
  const quantity = Number(form.quantity)
  if (!Number.isFinite(quantity) || quantity <= 0) {
    stockError.value = 'Quantity must be greater than zero.'
    return
  }
  const project = projects.value.find((item) => item.id === form.projectId)
  const record = {
    id: globalThis.crypto?.randomUUID?.() ?? `stock-${Date.now()}`,
    projectId: form.projectId,
    projectCode: project?.code || '',
    projectName: project?.name || '',
    storeName: form.storeName.trim(),
    movementType: form.movementType,
    material: form.material.trim(),
    quantity,
    unit: form.unit.trim(),
    unitCost: Number(form.unitCost || 0),
    reason: form.reason.trim(),
  }
  try {
    if (apiEnabled.value) {
      await apiRequest('/stock/movements', {
        method: 'POST',
        headers: { 'content-type': 'application/json' },
        body: JSON.stringify({ ...record, idempotencyKey: `stock-${record.id}` }),
      })
    }
    stockRecords.value.unshift(record)
    stockDialog.value?.close()
    notice.value = 'Stock movement recorded successfully.'
  } catch (error) {
    stockError.value = error.message || 'Stock movement could not be recorded.'
  }
}

const projectBudgetRows = computed(() => projects.value.map((project) => {
  const initialBudget = Number(project.budget || 0)
  const boqValue = boqRecords.value
    .filter((record) => record.projectId === project.id)
    .reduce((sum, record) => sum + Number(record.amount || 0), 0)
  const commitments = procurementRecords.value
    .filter((record) => record.projectId === project.id && record.status !== 'cancelled')
    .reduce((sum, record) => sum + Number(record.amount || 0), 0)
  const available = initialBudget - boqValue
  const utilization = initialBudget > 0 ? Math.round((boqValue / initialBudget) * 100) : 0
  return { project, initialBudget, boqValue, commitments, available, utilization }
}))

const labourDialog = ref(null)
const labourError = ref('')
const labourForm = ref({ projectId: null, recordType: 'labour', workDate: '', name: '', status: 'present', quantity: 1, hours: '', remarks: '' })

function loadLabourRecords() {
  try {
    const saved = JSON.parse(localStorage.getItem('buildtrack.labour') || '[]')
    return Array.isArray(saved) ? saved : []
  } catch {
    return []
  }
}

const labourRecords = ref(loadLabourRecords())
const labourHeadcount = computed(() => labourRecords.value.filter(record => record.recordType === 'labour' && record.status === 'present').reduce((sum, record) => sum + Number(record.quantity || 0), 0))
const equipmentCount = computed(() => labourRecords.value.filter(record => record.recordType === 'equipment').reduce((sum, record) => sum + Number(record.quantity || 0), 0))

watch(labourRecords, (value) => {
  localStorage.setItem('buildtrack.labour', JSON.stringify(value))
}, { deep: true })

function openLabourDialog() {
  labourError.value = ''
  labourForm.value = { projectId: projects.value[0]?.id ?? null, recordType: 'labour', workDate: '', name: '', status: 'present', quantity: 1, hours: '', remarks: '' }
  labourDialog.value?.showModal()
}

async function saveLabourRecord() {
  labourError.value = ''
  const form = labourForm.value
  if (!form.projectId || !form.workDate || !form.name.trim()) {
    labourError.value = 'Select a project, work date and enter a worker or equipment name.'
    return
  }
  const quantity = Number(form.quantity || 0)
  if (!Number.isFinite(quantity) || quantity <= 0) {
    labourError.value = 'Quantity or headcount must be greater than zero.'
    return
  }
  const project = projects.value.find((item) => item.id === form.projectId)
  const record = {
    id: globalThis.crypto?.randomUUID?.() ?? `labour-${Date.now()}`,
    projectId: form.projectId,
    projectCode: project?.code || '',
    projectName: project?.name || '',
    recordType: form.recordType,
    workDate: form.workDate,
    name: form.name.trim(),
    status: form.status,
    quantity,
    hours: Number(form.hours || 0),
    remarks: form.remarks.trim(),
  }
  try {
    if (apiEnabled.value && form.recordType === 'labour') {
      await apiRequest('/labour/attendance', {
        method: 'POST',
        headers: { 'content-type': 'application/json' },
        body: JSON.stringify({ projectId: form.projectId, workDate: form.workDate, workerName: form.name.trim(), status: form.status, headcount: quantity }),
      })
    }
    labourRecords.value.unshift(record)
    labourDialog.value?.close()
    notice.value = 'Labour / Equipment record added successfully.'
  } catch (error) {
    labourError.value = error.message || 'Record could not be added.'
  }
}

const contractorDialog = ref(null)
const contractorError = ref('')
const contractorForm = ref({ projectId: null, contractorName: '', mobilNo: '', scope: '', amount: '', progressPercent: 0, state: 'draft' })

function loadContractorRecords() {
  try {
    const saved = JSON.parse(localStorage.getItem('buildtrack.contractors') || '[]')
    return Array.isArray(saved) ? saved : []
  } catch {
    return []
  }
}

const contractorRecords = ref(loadContractorRecords())
const contractorWorkOrderValue = computed(() => contractorRecords.value.reduce((sum, record) => sum + Number(record.amount || 0), 0))
const activeContractorCount = computed(() => contractorRecords.value.filter(record => record.state !== 'closed' && record.state !== 'cancelled').length)

watch(contractorRecords, (value) => {
  localStorage.setItem('buildtrack.contractors', JSON.stringify(value))
}, { deep: true })

function openContractorDialog() {
  contractorError.value = ''
  contractorForm.value = { projectId: projects.value[0]?.id ?? null, contractorName: '', mobilNo: '', scope: '', amount: '', progressPercent: 0, state: 'draft' }
  contractorDialog.value?.showModal()
}

function saveContractorRecord() {
  contractorError.value = ''
  const form = contractorForm.value
  if (!form.projectId || !form.contractorName.trim() || !form.mobilNo.trim()) {
    contractorError.value = 'Select a project and enter contractor name and mobile number.'
    return
  }
  const amount = Number(form.amount || 0)
  const progressPercent = Number(form.progressPercent || 0)
  if (amount < 0 || progressPercent < 0 || progressPercent > 100) {
    contractorError.value = 'Amount must be valid and progress must be between 0 and 100.'
    return
  }
  const project = projects.value.find((item) => item.id === form.projectId)
  contractorRecords.value.unshift({
    id: globalThis.crypto?.randomUUID?.() ?? `wo-${Date.now()}`,
    projectId: form.projectId,
    projectCode: project?.code || '',
    projectName: project?.name || '',
    contractorName: form.contractorName.trim(),
    mobilNo: form.mobilNo.trim(),
    scope: form.scope.trim(),
    amount,
    progressPercent,
    state: form.state,
  })
  contractorDialog.value?.close()
  notice.value = 'Contractor work order added successfully.'
}

const billingDialog = ref(null)
const billingError = ref('')
const billingForm = ref({ projectId: null, billNo: '', partyName: '', billType: 'contractor', amount: '', paidAmount: '', state: 'draft' })

function loadBillingRecords() {
  try {
    const saved = JSON.parse(localStorage.getItem('buildtrack.billing') || '[]')
    return Array.isArray(saved) ? saved : []
  } catch {
    return []
  }
}

const billingRecords = ref(loadBillingRecords())
const billingTotal = computed(() => billingRecords.value.reduce((sum, record) => sum + Number(record.amount) || 0, 0))
const billingPaid = computed(() => billingRecords.value.reduce((sum, record) => sum + Number(record.paidAmount) || 0, 0))
const billingDues = computed(() => Math.max(0, billingTotal.value - billingPaid.value))

watch(billingRecords, (value) => {
  localStorage.setItem('buildtrack.billing', JSON.stringify(value))
}, { deep: true })

function openBillingDialog() {
  billingError.value = ''
  billingForm.value = { projectId: projects.value[0]?.id ?? null, billNo: '', partyName: '', billType: 'contractor', amount: '', paidAmount: '', state: 'draft' }
  billingDialog.value?.showModal()
}

async function saveBillingRecord() {
  billingError.value = ''
  const form = billingForm.value
  if (!form.projectId || !form.billNo.trim()) {
    billingError.value = 'Select a project and enter a bill number.'
    return
  }
  const amount = Number(form.amount || 0)
  const paidAmount = Number(form.paidAmount || 0)
  if (amount < 0 || paidAmount < 0 || paidAmount > amount) {
    billingError.value = 'Amount must be valid and paid amount cannot exceed the bill amount.'
    return
  }
  const project = projects.value.find((item) => item.id === form.projectId)
  const record = {
    id: globalThis.crypto?.randomUUID?.() ?? `bill-${Date.now()}`,
    projectId: form.projectId,
    projectCode: project?.code || '',
    projectName: project?.name || '',
    billNo: form.billNo.trim(),
    partyName: form.partyName.trim(),
    billType: form.billType,
    amount,
    paidAmount,
    state: form.state,
  }
  try {
    if (apiEnabled.value) {
      await apiRequest('/bills', {
        method: 'POST',
        headers: { 'content-type': 'application/json' },
        body: JSON.stringify({ projectId: form.projectId, billNo: form.billNo.trim(), partyName: form.partyName.trim(), billType: form.billType, amount, paidAmount, state: form.state }),
      })
    }
    billingRecords.value.unshift(record)
    billingDialog.value?.close()
    notice.value = 'Bill / payment record added successfully.'
  } catch (error) {
    billingError.value = error.message || 'Bill could not be added.'
  }
}

const qualityDialog = ref(null)
const qualityError = ref('')
const qualityForm = ref({ projectId: null, recordType: 'inspection', title: '', severity: 'medium', state: 'open', details: '' })

function loadQualityRecords() {
  try {
    const saved = JSON.parse(localStorage.getItem('buildtrack.quality') || '[]')
    return Array.isArray(saved) ? saved : []
  } catch {
    return []
  }
}

const qualityRecords = ref(loadQualityRecords())
const openQualityCount = computed(() => qualityRecords.value.filter(record => record.state !== 'closed' && record.state !== 'resolved').length)
const criticalQualityCount = computed(() => qualityRecords.value.filter(record => record.severity === 'critical' && record.state !== 'closed' && record.state !== 'resolved').length)

watch(qualityRecords, (value) => {
  localStorage.setItem('buildtrack.quality', JSON.stringify(value))
}, { deep: true })

function openQualityDialog() {
  qualityError.value = ''
  qualityForm.value = { projectId: projects.value[0]?.id ?? null, recordType: 'inspection', title: '', severity: 'medium', state: 'open', details: '' }
  qualityDialog.value?.showModal()
}

async function saveQualityRecord() {
  qualityError.value = ''
  const form = qualityForm.value
  if (!form.projectId || !form.title.trim()) {
    qualityError.value = 'Select a project and enter a record title.'
    return
  }
  const project = projects.value.find((item) => item.id === form.projectId)
  const record = {
    id: globalThis.crypto?.randomUUID?.() ?? `quality-${Date.now()}`,
    projectId: form.projectId,
    projectCode: project?.code || '',
    projectName: project?.name || '',
    recordType: form.recordType,
    title: form.title.trim(),
    severity: form.severity,
    state: form.state,
    details: form.details.trim(),
  }
  try {
    if (apiEnabled.value) {
      await apiRequest('/quality/records', {
        method: 'POST',
        headers: { 'content-type': 'application/json' },
        body: JSON.stringify(record),
      })
    }
    qualityRecords.value.unshift(record)
    qualityDialog.value?.close()
    notice.value = 'Quality / Safety record added successfully.'
  } catch (error) {
    qualityError.value = error.message || 'Quality / Safety record could not be added.'
  }
}

const documentDialog = ref(null)
const documentError = ref('')
const documentForm = ref({ projectId: null, title: '', category: 'drawing', revision: '', state: 'draft', details: '' })

function loadDocumentRecords() {
  try {
    const saved = JSON.parse(localStorage.getItem('buildtrack.documents') || '[]')
    return Array.isArray(saved) ? saved : []
  } catch {
    return []
  }
}

const documentRecords = ref(loadDocumentRecords())
watch(documentRecords, (value) => {
  localStorage.setItem('buildtrack.documents', JSON.stringify(value))
}, { deep: true })

function openDocumentDialog() {
  documentError.value = ''
  documentForm.value = { projectId: projects.value[0]?.id ?? null, title: '', category: 'drawing', revision: '', state: 'draft', details: '' }
  documentDialog.value?.showModal()
}

function saveDocumentRecord() {
  documentError.value = ''
  const form = documentForm.value
  if (!form.projectId || !form.title.trim()) {
    documentError.value = 'Select a project and enter a document title.'
    return
  }
  const project = projects.value.find((item) => item.id === form.projectId)
  documentRecords.value.unshift({
    id: globalThis.crypto?.randomUUID?.() ?? `document-${Date.now()}`,
    projectId: form.projectId,
    projectCode: project?.code || '',
    projectName: project?.name || '',
    title: form.title.trim(),
    category: form.category,
    revision: form.revision.trim(),
    state: form.state,
    details: form.details.trim(),
  })
  documentDialog.value?.close()
  notice.value = 'Document record added successfully.'
}

const reportProjectId = ref(null)
const reportSummary = computed(() => {
  const projectId = reportProjectId.value
  const inScope = (record) => !projectId || record.projectId === projectId
  const boqValue = boqRecords.value.filter(inScope).reduce((sum, record) => sum + Number(record.amount || 0), 0)
  const procurementValue = procurementRecords.value.filter(inScope).reduce((sum, record) => sum + Number(record.amount || 0), 0)
  const stockReceived = stockRecords.value.filter(record => inScope(record) && record.movementType === 'receipt').reduce((sum, record) => sum + Number(record.quantity || 0), 0)
  const stockIssued = stockRecords.value.filter(record => inScope(record) && record.movementType === 'issue').reduce((sum, record) => sum + Number(record.quantity || 0), 0)
  const billingValue = billingRecords.value.filter(inScope).reduce((sum, record) => sum + Number(record.amount || 0), 0)
  const paidValue = billingRecords.value.filter(inScope).reduce((sum, record) => sum + Number(record.paidAmount || 0), 0)
  const qualityOpen = qualityRecords.value.filter(record => inScope(record) && record.state !== 'closed' && record.state !== 'resolved').length
  return { boqValue, procurementValue, stockReceived, stockIssued, billingValue, paidValue, qualityOpen }
})

function exportReportCsv() {
  const project = projects.value.find((item) => item.id === reportProjectId.value)
  const rows = [
    ['Metric', 'Value'],
    ['Scope', project ? `${project.code} - ${project.name}` : 'All projects'],
    ['BOQ value', reportSummary.value.boqValue],
    ['Procurement value', reportSummary.value.procurementValue],
    ['Stock received', reportSummary.value.stockReceived],
    ['Stock issued', reportSummary.value.stockIssued],
    ['Billing value', reportSummary.value.billingValue],
    ['Paid amount', reportSummary.value.paidValue],
    ['Outstanding dues', Math.max(0, reportSummary.value.billingValue - reportSummary.value.paidValue)],
    ['Open quality records', reportSummary.value.qualityOpen],
  ]
  const csv = rows.map((row) => row.map((value) => `"${String(value).replaceAll('"', '""')}"`).join(',')).join('\n')
  const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }))
  const link = document.createElement('a')
  link.href = url
  link.download = `construction-report-${new Date().toISOString().slice(0, 10)}.csv`
  link.click()
  URL.revokeObjectURL(url)
  notice.value = 'Report exported successfully.'
}

const profileMenuOpen = ref(false)
const settingsDialog = ref(null)
const settingsError = ref('')
const settingsForm = ref({ displayName: '', email: '', notifications: true })

function toggleProfileMenu() {
  profileMenuOpen.value = !profileMenuOpen.value
}

function openSettings() {
  profileMenuOpen.value = false
  settingsForm.value = {
    displayName: apiUser.value?.name || 'Admin User',
    email: apiUser.value?.email || 'admin@buildtrack.local',
    notifications: true,
  }
  settingsDialog.value?.showModal()
}

function saveSettings() {
  settingsError.value = ''
  if (!settingsForm.value.displayName.trim() || !settingsForm.value.email.trim()) {
    settingsError.value = 'Display name and email are required.'
    return
  }
  if (apiUser.value) apiUser.value = { ...apiUser.value, name: settingsForm.value.displayName.trim() || apiUser.value.name, email: settingsForm.value.email.trim() }
  settingsDialog.value?.close()
  notice.value = 'Profile settings saved successfully.'
}

function logoutUser() {
  profileMenuOpen.value = false
  apiToken.value = ''
  apiUser.value = null
  apiEnabled.value = false
  approvals.value = []
  activePage.value = 'Dashboard'
  notice.value = 'You have been logged out.'
}
</script>

<template>
  <div class="cms-shell">
    <aside class="sidebar">
      <div class="brand"><span class="brand-mark"></span>BuildTrack CMS</div>
      <nav class="nav">
        <button v-for="page in pages" :key="page" :class="{ active: activePage === page || (activePage === 'Project Overview' && page === 'Projects') }" @click="selectPage(page)">{{ page }}</button>
      </nav>
    </aside>

    <main class="main">
      <header class="topbar">
        <h1>{{ activePage === 'Dashboard' ? 'Company Dashboard' : activePage === 'Project Overview' ? selectedProject?.name : activePage }}</h1>
        <div class="top-actions">
          <input class="search" placeholder="Search projects, POs, bills…">
          <div class="profile-menu">
            <button class="profile-button" type="button" aria-haspopup="menu" :aria-expanded="profileMenuOpen" @click="toggleProfileMenu">
              <span class="profile-avatar">{{ (apiUser?.name || 'Admin User').split(' ').map(part => part[0]).join('').slice(0, 2).toUpperCase() }}</span>
              <span class="profile-copy"><strong>{{ apiUser?.name || 'Admin User' }}</strong><small>{{ apiUser?.role || 'Administrator' }}</small></span>
              <span class="profile-chevron" aria-hidden="true">⌄</span>
            </button>
            <div v-if="profileMenuOpen" class="profile-dropdown" role="menu">
              <button type="button" role="menuitem" @click="selectedDemoAccount = 'admin'; profileMenuOpen = false; switchDemoAccount('admin')">Admin / Approver</button>
              <button type="button" role="menuitem" @click="selectedDemoAccount = 'requester'; profileMenuOpen = false; switchDemoAccount('requester')">Requester / Project Manager</button>
              <button type="button" role="menuitem" @click="openSettings">Settings</button>
              <button type="button" role="menuitem" class="danger-button" @click="logoutUser">Logout</button>
            </div>
          </div>
        </div>
      </header>

      <p v-if="notice" class="notice" role="status">{{ notice }}</p>

      <section v-if="activePage === 'Dashboard'">
        <div class="hero">
          <div><h2>Control every site from one place</h2><p>Track progress, materials, labour, contractor bills and actual costs across all projects.</p><button class="primary" type="button" @click="openProjectDialog">+ New Project</button><button class="secondary" type="button" @click="selectPage('Approvals')">Pending Approvals ({{ pendingApprovalCount }})</button></div>
          <div class="portfolio"><small>Portfolio projects</small><strong>{{ projects.length }}</strong><div class="bar"><span></span></div><div class="muted">{{ activeProjects }} active · {{ onHoldProjects }} on hold · {{ completedProjects }} completed</div></div>
        </div>

        <div class="kpis">
          <article class="kpi"><small>Total projects</small><strong>{{ projects.length }}</strong><span>In this browser</span></article>
          <article class="kpi"><small>Initial project budget</small><strong>₹{{ totalInitialBudget.toLocaleString('en-IN') }}</strong><span>Across all projects</span></article>
          <article class="kpi"><small>Actual cost</small><strong>₹0</strong><span>0% of budget</span></article>
          <article class="kpi"><small>Open commitments</small><strong>₹0</strong><span>0 open POs</span></article>
          <article class="kpi"><small>Vendor dues</small><strong>₹0</strong><span>0 overdue bills</span></article>
        </div>

        <div class="dashboard-grid">
          <article class="card"><h3>Projects</h3><div v-if="projects.length" class="dashboard-project-list"><button v-for="project in projects.slice(0, 4)" :key="project.id" class="project-row" type="button" :aria-label="`Open project ${project.code}: ${project.name}`" @click="openProject(project)"><span class="project-row-copy"><strong>{{ project.name }}</strong><span>{{ project.code }}<template v-if="project.client"> · {{ project.client }}</template></span></span><span class="project-row-action"><span class="status-pill">{{ project.status }}</span><span class="project-arrow" aria-hidden="true">›</span></span></button></div><div v-else class="empty">No projects yet</div></article>
          <article class="card"><h3>Needs your action</h3><div class="empty">No pending actions</div></article>
        </div>
      </section>

      <section v-else-if="activePage === 'Projects'" class="card page-card">
        <div class="page-heading"><div><h2>Projects</h2><p class="muted-text">Create and manage your project register.</p></div><button class="primary page-primary" type="button" @click="openProjectDialog">+ New Project</button></div>
        <div v-if="projects.length" class="project-grid">
          <button v-for="project in projects" :key="project.id" class="project-card" type="button" :aria-label="`Open project ${project.code}: ${project.name}`" @click="openProject(project)">
            <div class="project-card-heading"><div><span class="project-code">{{ project.code }}</span><h3>{{ project.name }}</h3></div><span class="status-pill">{{ project.status }}</span></div>
            <p v-if="project.client" class="project-client">Client: {{ project.client }}</p>
            <p v-if="project.clientPhone" class="project-client">Contact: {{ project.clientPhone }}</p>
            <p v-if="project.address" class="project-client">Address: {{ project.address }}</p>
            <dl class="project-details"><div><dt>Start</dt><dd>{{ project.startDate || 'Not set' }}</dd></div><div><dt>End</dt><dd>{{ project.endDate || 'Not set' }}</dd></div><div><dt>Budget</dt><dd>₹{{ project.budget.toLocaleString('en-IN') }}</dd></div></dl>
          </button>
        </div>
        <div v-else class="empty-state"><p>No projects added yet.</p><button class="primary dark-primary" type="button" @click="openProjectDialog">Create your first project</button></div>
      </section>

      <section v-else-if="activePage === 'Approvals'" class="card page-card approvals-page">
        <div class="page-heading"><div><h2>Approvals</h2><p class="muted-text">Create requests and process them through the approval workflow.</p></div><span class="approval-count">{{ pendingApprovalCount }} pending</span></div>

        <form class="approval-create-form" @submit.prevent="createApproval">
          <label>Project<select v-model="approvalForm.projectId" required><option :value="null" disabled>Select project</option><option v-for="project in projects" :key="project.id" :value="project.id">{{ project.code }} — {{ project.name }}</option></select></label>
          <label>Document type<select v-model="approvalForm.documentType"><option value="purchase_order">Purchase order</option><option value="ra_bill">RA bill</option><option value="expense">Expense</option><option value="stock_movement">Stock movement</option><option value="work_order">Work order</option></select></label>
          <label>Document title<input v-model="approvalForm.documentTitle" required maxlength="200" placeholder="e.g. PO-2026-001"></label>
          <label>Amount (₹)<input v-model="approvalForm.amount" type="number" min="0" step="0.01" placeholder="0.00"></label>
          <button class="primary dark-primary" type="submit">Submit approval</button>
        </form>

        <p v-if="approvalError" class="form-error" role="alert">{{ approvalError }}</p>
        <div v-if="approvals.length" class="approval-list">
          <article v-for="approval in approvals" :key="approval.id" class="approval-row">
            <div class="approval-details"><span class="project-code">{{ approval.document_type }}</span><h3>{{ approval.document_title }}</h3><p class="muted-text">Amount: ₹{{ Number(approval.amount || 0).toLocaleString('en-IN') }}</p><p class="muted-text">State: {{ approval.state }}</p></div>
            <div class="approval-actions">
              <button v-if="approval.state === 'draft'" class="secondary-dialog" type="button" @click="performApprovalAction(approval, 'submit')">Submit</button>
              <button v-if="approval.state === 'submitted' && approval.submitted_by !== apiUser?.id" class="primary dark-primary" type="button" @click="performApprovalAction(approval, 'approve')">Approve</button>
              <button v-if="approval.state === 'submitted' && approval.submitted_by !== apiUser?.id" class="danger-button" type="button" @click="performApprovalAction(approval, 'reject')">Reject</button>
              <p v-if="approval.state === 'submitted' && approval.submitted_by === apiUser?.id" class="maker-checker-note">Maker-checker: switch to Admin / Approver to approve this request.</p>
              <button v-if="approval.state === 'approved'" class="primary dark-primary" type="button" @click="performApprovalAction(approval, 'post')">Post</button>
              <span v-if="['rejected','posted','closed','cancelled'].includes(approval.state)" class="status-pill">{{ approval.state }}</span>
            </div>
          </article>
        </div>
        <div v-else class="empty-state"><span class="approval-check" aria-hidden="true">✓</span><h3>No approval requests</h3><p>Create the first approval request above.</p></div>
      </section>

      <section v-else-if="activePage === 'Project Overview' && selectedProject" class="card page-card">
        <div class="page-heading project-overview-heading"><div><button class="back-link" type="button" @click="selectPage('Projects')">← Back to Projects</button><div class="project-overview-title"><span class="project-code">{{ selectedProject.code }}</span><span class="status-pill">{{ selectedProject.status }}</span></div><h2>{{ selectedProject.name }}</h2></div><div class="project-management-actions"><button class="secondary-dialog" type="button" @click="openProjectDialog(selectedProject)">Edit project</button><button class="danger-button" type="button" @click="requestProjectDelete(selectedProject)">Delete project</button></div></div>
        <div class="project-overview-grid">
          <article class="project-overview-item"><span>Client</span><strong>{{ selectedProject.client || 'Not set' }}</strong></article>
          <article class="project-overview-item"><span>Client contact number</span><strong>{{ selectedProject.clientPhone || 'Not set' }}</strong></article>
          <article class="project-overview-item"><span>Project address</span><strong>{{ selectedProject.address || 'Not set' }}</strong></article>
          <article class="project-overview-item"><span>Start date</span><strong>{{ selectedProject.startDate || 'Not set' }}</strong></article>
          <article class="project-overview-item"><span>Target end date</span><strong>{{ selectedProject.endDate || 'Not set' }}</strong></article>
          <article class="project-overview-item"><span>Initial budget</span><strong>₹{{ selectedProject.budget.toLocaleString('en-IN') }}</strong></article>
        </div>
        <section class="project-plan-section" aria-labelledby="project-plan-title">
          <div class="project-plan-heading"><div><h3 id="project-plan-title">Project plan image</h3><p class="muted-text">Upload a PNG drawing or site plan (maximum 750 KB).</p></div><label class="upload-button" :class="{ 'is-disabled': isReadingPlanImage }">{{ isReadingPlanImage ? 'Reading image…' : selectedProject.planImage ? 'Replace PNG' : 'Upload PNG' }}<input class="visually-hidden-file" type="file" accept="image/png,.png" :disabled="isReadingPlanImage" aria-label="Upload project plan PNG" @change="updateProjectPlanImage"></label></div>
          <p v-if="planImageError" class="form-error" role="alert">{{ planImageError }}</p>
          <figure v-if="selectedProject.planImage" class="project-plan-preview"><img :src="selectedProject.planImage" :alt="`Project plan for ${selectedProject.name}`"><figcaption>{{ selectedProject.planImageName || 'Project plan PNG' }}</figcaption></figure>
          <p v-else class="plan-empty">No project plan image uploaded.</p>
          <p class="demo-storage-note">Demo mode: this image is stored in this browser only.</p>
        </section>
      </section>

      <section v-else-if="activePage === 'Schedule & DPR'" class="card page-card schedule-page">
        <div class="page-heading"><div><h2>Schedule & DPR</h2><p class="muted-text">Plan activities and submit daily progress reports.</p></div></div>
        <p v-if="scheduleError" class="form-error" role="alert">{{ scheduleError }}</p>
        <label class="form-field schedule-project-select">Project<select v-model="scheduleProjectId" @change="dprForm.projectId = scheduleProjectId; loadScheduleData(scheduleProjectId)"><option :value="null">Select a project</option><option v-for="project in projects" :key="project.id" :value="project.id">{{ project.code }} — {{ project.name }}</option></select></label>

        <div class="schedule-grid">
          <article class="schedule-panel"><div class="panel-heading"><div><p class="eyebrow">SCHEDULE</p><h3>Tasks</h3></div></div>
            <form class="compact-form" @submit.prevent="createScheduleTask">
              <label>Code<input v-model="scheduleForm.code" required maxlength="40" placeholder="TASK-001"></label>
              <label>Task name<input v-model="scheduleForm.name" required maxlength="180" placeholder="Foundation work"></label>
              <label>Start<input v-model="scheduleForm.plannedStart" type="date" required></label>
              <label>End<input v-model="scheduleForm.plannedEnd" type="date" required :min="scheduleForm.plannedStart || undefined"></label>
              <label>Owner<input v-model="scheduleForm.ownerName" maxlength="120" placeholder="Optional"></label>
              <label>Progress (%)<input v-model.number="scheduleForm.progressPercent" type="number" min="0" max="100"></label>
              <button class="primary dark-primary" type="submit">Add task</button>
            </form>
            <div v-if="scheduleTasks.length" class="schedule-list"><article v-for="task in scheduleTasks" :key="task.id" class="schedule-row"><div><span class="project-code">{{ task.code }}</span><h4>{{ task.name }}</h4><p>{{ task.planned_start }} to {{ task.planned_end }}<template v-if="task.owner_name"> · {{ task.owner_name }}</template></p></div><div class="progress-wrap"><strong>{{ task.progress_percent }}%</strong><span>{{ task.status }}</span></div></article></div>
            <div v-else class="empty">No schedule tasks added yet</div>
          </article>

          <article class="schedule-panel"><div class="panel-heading"><div><p class="eyebrow">FIELD EXECUTION</p><h3>Daily Progress Reports</h3></div></div>
            <form class="compact-form" @submit.prevent="createDpr">
              <label>Project<select v-model="dprForm.projectId" @change="scheduleProjectId = dprForm.projectId; loadScheduleData(dprForm.projectId)"><option :value="null">Select a project</option><option v-for="project in projects" :key="project.id" :value="project.id">{{ project.code }} — {{ project.name }}</option></select></label>
              <label>Work date<input v-model="dprForm.workDate" type="date" required></label>
              <label>Shift<select v-model="dprForm.shift"><option value="day">Day</option><option value="night">Night</option></select></label>
              <label>Weather<input v-model="dprForm.weather" maxlength="100" placeholder="Sunny / Rainy"></label>
              <label>Completed quantity<input v-model.number="dprForm.completedQuantity" type="number" min="0" step="0.001"></label>
              <label class="full-label">Activities<textarea v-model="dprForm.activities" rows="3" maxlength="1000" placeholder="Work completed today"></textarea></label>
              <label class="full-label">Remarks<textarea v-model="dprForm.remarks" rows="2" maxlength="1000" placeholder="Delays, safety issues or observations"></textarea></label>
              <label class="check-label"><input v-model="dprForm.submit" type="checkbox"> Submit for manager review</label>
              <button class="primary dark-primary" type="submit">Create DPR</button>
            </form>
            <div v-if="dprs.length" class="schedule-list"><article v-for="dpr in dprs" :key="dpr.id" class="schedule-row"><div><span class="project-code">{{ dpr.work_date }} · {{ dpr.shift }}</span><h4>{{ dpr.activities || 'Daily progress report' }}</h4><p>{{ dpr.completed_quantity }} units<template v-if="dpr.remarks"> · {{ dpr.remarks }}</template></p></div><div class="dpr-actions"><span class="status-pill">{{ dpr.state }}</span><template v-if="dpr.state === 'submitted'"><button type="button" class="approve-button" @click="reviewDpr(dpr, 'approved')">Approve</button><button type="button" class="return-button" @click="reviewDpr(dpr, 'returned')">Return</button></template></div></article></div>
            <div v-else class="empty">No DPRs added yet</div>
          </article>
        </div>
      </section>

      <section v-else-if="activePage === 'BOQ & Budget'" class="card page-card boq-page">
        <div class="page-heading">
          <div><h2>BOQ & Budget</h2><p class="muted-text">Manage quantities, rates and approved project budget items.</p></div>
          <button class="primary dark-primary" type="button" @click="openBoqDialog">+ Add BOQ Record</button>
        </div>
        <div class="boq-summary">
          <article><span>Total BOQ value</span><strong>₹{{ boqTotal.toLocaleString('en-IN') }}</strong></article>
          <article><span>BOQ items</span><strong>{{ boqRecords.length }}</strong></article>
        </div>
        <div v-if="boqRecords.length" class="boq-table-wrap">
          <table class="boq-table">
            <thead><tr><th>Item</th><th>Project</th><th>Description</th><th>Unit</th><th>Quantity</th><th>Rate</th><th>Amount</th></tr></thead>
            <tbody><tr v-for="record in boqRecords" :key="record.id"><td><strong>{{ record.itemCode }}</strong></td><td><strong>{{ record.projectCode }}</strong><small>{{ record.projectName }}</small></td><td>{{ record.description }}</td><td>{{ record.unit || '—' }}</td><td>{{ record.quantity }}</td><td>₹{{ record.rate.toLocaleString('en-IN') }}</td><td><strong>₹{{ record.amount.toLocaleString('en-IN') }}</strong></td></tr></tbody>
          </table>
        </div>
        <div v-else class="empty-state"><h3>No BOQ & Budget records added yet</h3><p>Add an item to begin building the project budget.</p></div>

        <div class="project-budget-section">
          <h3>Project-wise budget</h3>
          <div v-if="projects.length" class="project-budget-table-wrap">
            <table class="project-budget-table">
              <thead>
                <tr>
                  <th>Project</th>
                  <th>Initial budget</th>
                  <th>BOQ value</th>
                  <th>Commitments</th>
                  <th>Available</th>
                  <th>Utilization</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in projectBudgetRows" :key="row.project.id">
                  <td><strong>{{ row.project.name }}</strong><br><span class="muted-text">{{ row.project.code }}</span></td>
                  <td>₹{{ row.initialBudget.toLocaleString('en-IN') }}</td>
                  <td>₹{{ row.boqValue.toLocaleString('en-IN') }}</td>
                  <td>₹{{ row.commitments.toLocaleString('en-IN') }}</td>
                  <td>₹{{ row.available.toLocaleString('en-IN') }}</td>
                  <td>
                    <div class="utilization-bar" role="progressbar" :aria-valuenow="row.utilization" aria-valuemin="0" aria-valuemax="100">
                      <div class="utilization-fill" :style="{ width: `${Math.min(row.utilization, 100)}%` }"></div>
                    </div>
                    <div class="utilization-text">{{ row.utilization }}%</div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-else class="empty-state"><p>No projects found. Create a project to manage its budget.</p></div>
        </div>
      </section>

      <section v-else-if="activePage === 'Procurement'" class="card page-card procurement-page">
        <div class="page-heading">
          <div><h2>Procurement</h2><p class="muted-text">Manage purchase orders, vendors and procurement commitments.</p></div>
          <button class="primary dark-primary" type="button" @click="openProcurementDialog">+ Add PO Record</button>
        </div>
        <div class="boq-summary procurement-summary">
          <article><span>Total purchase value</span><strong>₹{{ procurementTotal.toLocaleString('en-IN') }}</strong></article>
          <article><span>Purchase orders</span><strong>{{ procurementRecords.length }}</strong></article>
          <article><span>Open orders</span><strong>{{ procurementRecords.filter(record => record.status !== 'closed' && record.status !== 'cancelled').length }}</strong></article>
        </div>
        <div v-if="procurementRecords.length" class="boq-table-wrap">
          <table class="boq-table procurement-table">
            <thead><tr><th>PO number</th><th>Project</th><th>Vendor</th><th>Category</th><th>Description</th><th>Amount</th><th>Status</th></tr></thead>
            <tbody><tr v-for="record in procurementRecords" :key="record.id"><td><strong>{{ record.poNumber }}</strong></td><td><strong>{{ record.projectCode }}</strong><small>{{ record.projectName }}</small></td><td>{{ record.vendor }}</td><td class="capitalize">{{ record.category }}</td><td>{{ record.description || '—' }}</td><td><strong>₹{{ record.amount.toLocaleString('en-IN') }}</strong></td><td><span class="status-pill">{{ record.status }}</span></td></tr></tbody>
          </table>
        </div>
        <div v-else class="empty-state"><h3>No procurement records added yet</h3><p>Create the first purchase order for a project.</p></div>
      </section>

      <section v-else-if="activePage === 'Stores & Stock'" class="card page-card stock-page">
        <div class="page-heading">
          <div><h2>Stores & Stock</h2><p class="muted-text">Record material receipts and issues across project stores.</p></div>
          <button class="primary dark-primary" type="button" @click="openStockDialog">+ Add Stock Movement</button>
        </div>
        <div class="boq-summary stock-summary">
          <article><span>Total received quantity</span><strong>{{ stockReceiptQuantity.toLocaleString('en-IN') }}</strong></article>
          <article><span>Total issued quantity</span><strong>{{ stockIssueQuantity.toLocaleString('en-IN') }}</strong></article>
          <article><span>Stock movements</span><strong>{{ stockRecords.length }}</strong></article>
        </div>
        <div v-if="stockRecords.length" class="boq-table-wrap">
          <table class="boq-table stock-table">
            <thead><tr><th>Material</th><th>Stores name</th><th>Project</th><th>Movement</th><th>Quantity</th><th>Unit cost</th><th>Reason</th></tr></thead>
            <tbody><tr v-for="record in stockRecords" :key="record.id"><td><strong>{{ record.material }}</strong></td><td><strong>{{ record.storeName || '—' }}</strong></td><td><strong>{{ record.projectCode }}</strong><small>{{ record.projectName }}</small></td><td><span class="status-pill" :class="record.movementType === 'receipt' ? 'receipt-pill' : 'issue-pill'">{{ record.movementType }}</span></td><td>{{ record.quantity }} {{ record.unit }}</td><td>₹{{ record.unitCost.toLocaleString('en-IN') }}</td><td>{{ record.reason || '—' }}</td></tr></tbody>
          </table>
        </div>
        <div v-else class="empty-state"><h3>No stock movements recorded yet</h3><p>Add a material receipt or issue for a project.</p></div>
      </section>

      <section v-else-if="activePage === 'Labour & Equipment'" class="card page-card labour-page">
        <div class="page-heading"><div><h2>Labour & Equipment</h2><p class="muted-text">Track workforce attendance and equipment deployment.</p></div><button class="primary dark-primary" type="button" @click="openLabourDialog">+ Add Labour / Equipment</button></div>
        <div class="boq-summary labour-summary"><article><span>Present headcount</span><strong>{{ labourHeadcount }}</strong></article><article><span>Equipment deployed</span><strong>{{ equipmentCount }}</strong></article><article><span>Total records</span><strong>{{ labourRecords.length }}</strong></article></div>
        <div v-if="labourRecords.length" class="boq-table-wrap"><table class="boq-table labour-table"><thead><tr><th>Type</th><th>Name</th><th>Project</th><th>Date</th><th>Status / Quantity</th><th>Hours</th><th>Remarks</th></tr></thead><tbody><tr v-for="record in labourRecords" :key="record.id"><td><span class="status-pill" :class="record.recordType === 'labour' ? 'labour-pill' : 'equipment-pill'">{{ record.recordType }}</span></td><td><strong>{{ record.name }}</strong></td><td><strong>{{ record.projectCode }}</strong><small>{{ record.projectName }}</small></td><td>{{ record.workDate }}</td><td>{{ record.recordType === 'labour' ? record.status : record.quantity }}</td><td>{{ record.hours || '—' }}</td><td>{{ record.remarks || '—' }}</td></tr></tbody></table></div>
        <div v-else class="empty-state"><h3>No labour or equipment records added yet</h3><p>Add attendance or equipment deployment for a project.</p></div>
      </section>

      <section v-else-if="activePage === 'Contractors'" class="card page-card contractor-page">
        <div class="page-heading"><div><h2>Contractors</h2><p class="muted-text">Manage contractor work orders, scope and progress.</p></div><button class="primary dark-primary" type="button" @click="openContractorDialog">+ Add Contractor</button></div>
        <div class="boq-summary contractor-summary"><article><span>Total work order value</span><strong>₹{{ contractorWorkOrderValue.toLocaleString('en-IN') }}</strong></article><article><span>Active contractors</span><strong>{{ activeContractorCount }}</strong></article><article><span>Work orders</span><strong>{{ contractorRecords.length }}</strong></article></div>
        <div v-if="contractorRecords.length" class="boq-table-wrap"><table class="boq-table contractor-table"><thead><tr><th>Contractor</th><th>Mobile number</th><th>Project</th><th>Scope</th><th>Amount</th><th>Progress</th><th>Status</th></tr></thead><tbody><tr v-for="record in contractorRecords" :key="record.id"><td><strong>{{ record.contractorName }}</strong></td><td>{{ record.mobilNo || '—' }}</td><td><strong>{{ record.projectCode }}</strong><small>{{ record.projectName }}</small></td><td>{{ record.scope || '—' }}</td><td>₹{{ record.amount.toLocaleString('en-IN') }}</td><td>{{ record.progressPercent }}%</td><td><span class="status-pill">{{ record.state }}</span></td></tr></tbody></table></div>
        <div v-else class="empty-state"><h3>No contractors added yet</h3><p>Create the first contractor work order for a project.</p></div>
      </section>

      <section v-else-if="activePage === 'Billing & Payments'" class="card page-card billing-page">
        <div class="page-heading"><div><h2>Billing & Payments</h2><p class="muted-text">Track contractor bills, payments and outstanding dues.</p></div><button class="primary dark-primary" type="button" @click="openBillingDialog">+ Add Bill / Payment</button></div>
        <div class="boq-summary billing-summary"><article><span>Total billed</span><strong>₹{{ billingTotal.toLocaleString('en-IN') }}</strong></article><article><span>Paid amount</span><strong>₹{{ billingPaid.toLocaleString('en-IN') }}</strong></article><article><span>Outstanding dues</span><strong>₹{{ billingDues.toLocaleString('en-IN') }}</strong></article></div>
        <div v-if="billingRecords.length" class="boq-table-wrap"><table class="boq-table billing-table"><thead><tr><th>Bill number</th><th>Party</th><th>Project</th><th>Type</th><th>Amount</th><th>Paid</th><th>Due</th><th>Status</th></tr></thead><tbody><tr v-for="record in billingRecords" :key="record.id"><td><strong>{{ record.billNo }}</strong></td><td>{{ record.partyName || '—' }}</td><td><strong>{{ record.projectCode }}</strong><small>{{ record.projectName }}</small></td><td class="capitalize">{{ record.billType }}</td><td>₹{{ record.amount.toLocaleString('en-IN') }}</td><td>₹{{ record.paidAmount.toLocaleString('en-IN') }}</td><td>₹{{{
      (record.amount - record.paidAmount).toLocaleString('en-IN')
    }}</td><td><span class="status-pill">{{ record.state }}</span></td></tr></tbody>
          </table>
        </div>
        <div v-else class="empty-state"><h3>No billing or payment records added yet</h3><p>Add a bill or payment record for a project.</p></div>
      </section>

      <section v-else-if="activePage === 'Quality & Safety'" class="card page-card quality-page">
        <div class="page-heading"><div><h2>Quality & Safety</h2><p class="muted-text">Track inspections, safety observations and corrective actions.</p></div><button class="primary dark-primary" type="button" @click="openQualityDialog">+ Add Quality / Safety Record</button></div>
        <div class="boq-summary quality-summary"><article><span>Open records</span><strong>{{ openQualityCount }}</strong></article><article><span>Critical issues</span><strong>{{ criticalQualityCount }}</strong></article><article><span>Total records</span><strong>{{ qualityRecords.length }}</strong></article></div>
        <div v-if="qualityRecords.length" class="boq-table-wrap"><table class="boq-table quality-table"><thead><tr><th>Record</th><th>Project</th><th>Type</th><th>Severity</th><th>Status</th><th>Details</th></tr></thead><tbody><tr v-for="record in qualityRecords" :key="record.id"><td><strong>{{ record.title }}</strong></td><td><strong>{{ record.projectCode }}</strong><small>{{ record.projectName }}</small></td><td class="capitalize">{{ record.category }}</td><td><span class="severity-pill" :class="`severity-${record.severity}`">{{ record.severity }}</span></td><td><span class="status-pill">{{ record.state }}</span></td><td>{{ record.details || '—' }}</td></tr></tbody></table></div>
        <div v-else class="empty-state"><h3>No documents added yet</h3><p>Add a document record for a project.</p></div>
      </section>

      <section v-else-if="activePage === 'Reports'" class="card page-card reports-page">
        <div class="page-heading">
          <div><h2>Reports</h2><p class="muted-text">Review project-wide financial, stock and quality performance.</p></div>
          <button class="primary dark-primary" type="button" @click="exportReportCsv">Export CSV</button>
        </div>
        <label class="form-field report-project-select">Project scope<select v-model="reportProjectId"><option :value="null">All projects</option><option v-for="project in projects" :key="project.id" :value="project.id">{{ project.code }} — {{ project.name }}</option></select></label>
        <div class="report-grid">
          <article><span>BOQ value</span><strong>₹{{ reportSummary.boqValue.toLocaleString('en-IN') }}</strong></article>
          <article><span>Procurement commitments</span><strong>₹{{ reportSummary.procurementValue.toLocaleString('en-IN') }}</strong></article>
          <article><span>Stock received</span><strong>{{ reportSummary.stockReceived.toLocaleString('en-IN') }}</strong></article>
          <article><span>Stock issued</span><strong>{{ reportSummary.stockIssued.toLocaleString('en-IN') }}</strong></article>
          <article><span>Total billing</span><strong>₹{{ reportSummary.billingValue.toLocaleString('en-IN') }}</strong></article>
          <article><span>Paid amount</span><strong>₹{{ reportSummary.paidValue.toLocaleString('en-IN') }}</strong></article>
          <article><span>Outstanding dues</span><strong>₹{{ Math.max(0, reportSummary.billingValue - reportSummary.paidValue).toLocaleString('en-IN') }}</strong></article>
          <article><span>Open quality records</span><strong>{{ reportSummary.qualityOpen }}</strong></article>
        </div>
      </section>

      <section v-else class="card page-card"><div class="page-heading"><h2>{{ activePage }}</h2><button class="primary" type="button">+ Add Record</button></div><div class="empty">No {{ activePage.toLowerCase() }} records added yet</div></section>
    </main>

    <dialog ref="projectDialog" class="project-dialog" aria-labelledby="project-dialog-title" @click.self="projectDialog?.close()">
      <form class="project-form" @submit.prevent="saveProject">
        <div class="dialog-heading"><div><p class="eyebrow">PROJECT SETUP</p><h2 id="project-dialog-title">{{ editingProjectId ? 'Edit project' : 'Create a project' }}</h2><p class="muted-text">{{ editingProjectId ? 'Update project details.' : 'Add the basics to create a planned project.' }}</p></div><button class="icon-button" type="button" aria-label="Close dialog" @click="projectDialog?.close()">×</button></div>
        <p v-if="projectError" class="form-error" role="alert">{{ projectError }}</p>
        <div class="form-grid">
          <label class="form-field">Project name <span aria-hidden="true">*</span><input v-model="projectForm.name" required maxlength="120" placeholder="e.g. Riverside Tower" autofocus></label>
          <label class="form-field">Project code <span aria-hidden="true">*</span><input v-model="projectForm.code" required maxlength="40" placeholder="e.g. RIV-001"></label>
          <label class="form-field full-field">Client <span class="optional-label">(optional)</span><input v-model="projectForm.client" maxlength="120" placeholder="Client or organization"></label>
          <label class="form-field">Client contact number <span class="optional-label">(optional)</span><input v-model="projectForm.clientPhone" type="tel" maxlength="30" placeholder="e.g. +91 98765 43210"></label>
          <label class="form-field full-field">Project address <span class="optional-label">(optional)</span><textarea v-model="projectForm.address" rows="3" maxlength="500" placeholder="Site address"></textarea></label>
          <label class="form-field">Start date <span class="optional-label">(optional)</span><input v-model="projectForm.startDate" type="date"></label>
          <label class="form-field">Target end date <span class="optional-label">(optional)</span><input v-model="projectForm.endDate" type="date" :min="projectForm.startDate || undefined"></label>
          <label class="form-field full-field">Initial budget (₹) <span class="optional-label">(optional)</span><input v-model="projectForm.budget" type="number" min="0" step="0.01" placeholder="0.00"></label>
          <label class="form-field full-field">Project plan image (PNG) <span class="optional-label">(optional, max 750 KB)</span><input type="file" accept="image/png,.png" :disabled="isReadingPlanImage" @change="handlePlanImageSelection"></label>
        </div>
        <p v-if="planImageError" class="form-error" role="alert">{{ planImageError }}</p>
        <figure v-if="planImageData" class="project-plan-preview form-plan-preview"><img :src="planImageData" alt="Preview of selected project plan"><figcaption>{{ planImageName }}</figcaption></figure>
        <div class="dialog-actions"><button class="secondary-dialog" type="button" @click="projectDialog?.close()">Cancel</button><button class="primary dark-primary" type="submit" :disabled="isReadingPlanImage">{{ isReadingPlanImage ? 'Reading image…' : editingProjectId ? 'Save changes' : 'Create project' }}</button></div>
      </form>
    </dialog>

    <dialog ref="deleteDialog" class="delete-dialog" aria-labelledby="delete-dialog-title">
      <div class="delete-dialog-content">
        <p class="eyebrow danger-eyebrow">DELETE PROJECT</p>
        <h2 id="delete-dialog-title">Delete {{ projectToDelete?.name }}?</h2>
        <p>This removes the project from this browser. This action cannot be undone.</p>
        <div class="dialog-actions"><button class="secondary-dialog" type="button" @click="cancelProjectDelete">Cancel</button><button class="danger-button" type="button" @click="deleteProject">Delete project</button></div>
      </div>
    </dialog>

    <dialog ref="boqDialog" class="project-dialog boq-dialog" aria-labelledby="boq-dialog-title" @click.self="boqDialog?.close()">
      <form class="project-form" @submit.prevent="saveBoqRecord">
        <div class="dialog-heading"><div><p class="eyebrow">BOQ & BUDGET</p><h2 id="boq-dialog-title">Add BOQ record</h2><p class="muted-text">Add an item, quantity and rate to calculate the budget amount.</p></div><button class="icon-button" type="button" aria-label="Close dialog" @click="boqDialog?.close()">×</button></div>
        <p v-if="boqError" class="form-error" role="alert">{{ boqError }}</p>
        <div class="form-grid">
          <label class="form-field full-field">Project<select v-model="boqForm.projectId" required><option :value="null" disabled>Select project</option><option v-for="project in projects" :key="project.id" :value="project.id">{{ project.code }} — {{ project.name }}</option></select></label>
          <label class="form-field">Item code<input v-model="boqForm.itemCode" required maxlength="40" placeholder="e.g. CIV-001"></label>
          <label class="form-field">Unit<input v-model="boqForm.unit" maxlength="20" placeholder="m3 / sq ft / nos"></label>
          <label class="form-field full-field">Description<input v-model="boqForm.description" required maxlength="240" placeholder="Describe the BOQ work item"></label>
          <label class="form-field">Quantity<input v-model="boqForm.quantity" type="number" min="0" step="0.001" placeholder="0"></label>
          <label class="form-field">Rate (₹)<input v-model="boqForm.rate" type="number" min="0" step="0.01" placeholder="0.00"></label>
        </div>
        <div class="dialog-actions"><button class="secondary-dialog" type="button" @click="boqDialog?.close()">Cancel</button><button class="primary dark-primary" type="submit">Add record</button></div>
      </form>
    </dialog>

    <dialog ref="procurementDialog" class="project-dialog boq-dialog" aria-labelledby="procurement-dialog-title" @click.self="procurementDialog?.close()">
      <form class="project-form" @submit.prevent="saveProcurementRecord">
        <div class="dialog-heading"><div><p class="eyebrow">PROCUREMENT</p><h2 id="procurement-dialog-title">Add purchase order</h2><p class="muted-text">Record a vendor commitment for a project.</p></div><button class="icon-button" type="button" aria-label="Close dialog" @click="procurementDialog?.close()">×</button></div>
        <p v-if="procurementError" class="form-error" role="alert">{{ procurementError }}</p>
        <div class="form-grid">
          <label class="form-field full-field">Project<select v-model="procurementForm.projectId" required><option :value="null" disabled>Select project</option><option v-for="project in projects" :key="project.id" :value="project.id">{{ project.code }} — {{ project.name }}</option></select></label>
          <label class="form-field">PO number<input v-model="procurementForm.poNumber" required maxlength="40" placeholder="e.g. PO-2026-001"></label>
          <label class="form-field">Vendor<input v-model="procurementForm.vendor" required maxlength="120" placeholder="Vendor name"></label>
          <label class="form-field">Category<select v-model="procurementForm.category"><option value="materials">Materials</option><option value="services">Services</option><option value="equipment">Equipment</option><option value="subcontract">Subcontract</option></select></label>
          <label class="form-field">Status<select v-model="procurementForm.status"><option value="draft">Draft</option><option value="submitted">Submitted</option><option value="approved">Approved</option><option value="ordered">Ordered</option><option value="closed">Closed</option><option value="cancelled">Cancelled</option></select></label>
          <label class="form-field full-field">Description<textarea v-model="procurementForm.description" rows="3" maxlength="500" placeholder="Purchase order details"></textarea></label>
          <label class="form-field full-field">Amount (₹)<input v-model="procurementForm.amount" type="number" min="0" step="0.01" placeholder="0.00"></label>
        </div>
        <div class="dialog-actions"><button class="secondary-dialog" type="button" @click="procurementDialog?.close()">Cancel</button><button class="primary dark-primary" type="submit">Add record</button></div>
      </form>
    </dialog>

    <dialog ref="stockDialog" class="project-dialog boq-dialog" aria-labelledby="stock-dialog-title" @click.self="stockDialog?.close()">
      <form class="project-form" @submit.prevent="saveStockRecord">
        <div class="dialog-heading"><div><p class="eyebrow">STOCK MOVEMENT</p><h2 id="stock-dialog-title">Add stock record</h2><p class="muted-text">Record material receipts or issues for a project.</p></div><button class="icon-button" type="button" aria-label="Close dialog" @click="stockDialog?.close()">×</button></div>
        <p v-if="stockError" class="form-error" role="alert">{{ stockError }}</p>
        <div class="form-grid">
          <label class="form-field full-field">Project<select v-model="stockForm.projectId" required><option :value="null" disabled>Select project</option><option v-for="project in projects" :key="project.id" :value="project.id">{{ project.code }} — {{ project.name }}</option></select></label>
          <label class="form-field">Movement type<select v-model="stockForm.movementType"><option value="receipt">Receipt</option><option value="issue">Issue</option></select></label>
          <label class="form-field">Material<input v-model="stockForm.material" required maxlength="120" placeholder="e.g. Cement"></label>
          <label class="form-field full-field">Stores name<input v-model="stockForm.storeName" required maxlength="120" placeholder="e.g. Main Site Store"></label>
          <label class="form-field">Quantity<input v-model="stockForm.quantity" type="number" min="0" step="0.001" placeholder="0"></label>
          <label class="form-field">Unit<select v-model="stockForm.unit"><option value="bags">Bags</option><option value="liters">Liters</option><option value="kgs">Kilograms</option><option value="nos">Nos</option></select></label>
          <label class="form-field">Unit cost (₹)<input v-model="stockForm.unitCost" type="number" min="0" step="0.01" placeholder="0.00"></label>
          <label class="form-field">Reason<textarea v-model="stockForm.reason" rows="2" maxlength="500" placeholder="Optional"></textarea></label>
        </div>
        <div class="dialog-actions"><button class="secondary-dialog" type="button" @click="stockDialog?.close()">Cancel</button><button class="primary dark-primary" type="submit">Add record</button></div>
      </form>
    </dialog>

    <dialog ref="labourDialog" class="project-dialog boq-dialog" aria-labelledby="labour-dialog-title" @click.self="labourDialog?.close()">
      <form class="project-form" @submit.prevent="saveLabourRecord">
        <div class="dialog-heading"><div><p class="eyebrow">LABOUR & EQUIPMENT</p><h2 id="labour-dialog-title">Add labour or equipment record</h2><p class="muted-text">Record workforce attendance or equipment deployment.</p></div><button class="icon-button" type="button" aria-label="Close dialog" @click="labourDialog?.close()">×</button></div>
        <p v-if="labourError" class="form-error" role="alert">{{ labourError }}</p>
        <div class="form-grid">
          <label class="form-field full-field">Project<select v-model="labourForm.projectId" required><option :value="null" disabled>Select project</option><option v-for="project in projects" :key="project.id" :value="project.id">{{ project.code }} — {{ project.name }}</option></select></label>
          <label class="form-field">Record type<select v-model="labourForm.recordType"><option value="labour">Labour</option><option value="equipment">Equipment</option></select></label>
          <label class="form-field">Work date<input v-model="labourForm.workDate" type="date" required></label>
          <label class="form-field full-field">{{ labourForm.recordType === 'labour' ? 'Worker / team name' : 'Equipment name' }}<input v-model="labourForm.name" required maxlength="120" :placeholder="labourForm.recordType === 'labour' ? 'e.g. Mason Team A' : 'e.g. Excavator EX-01'"></label>
          <label v-if="labourForm.recordType === 'labour'" class="form-field">Attendance status<select v-model="labourForm.status"><option value="present">Present</option><option value="absent">Absent</option><option value="leave">Leave</option><option value="half_day">Half day</option></select></label>
          <label v-if="labourForm.recordType === 'labour'" class="form-field">Headcount<input v-model="labourForm.quantity" type="number" min="1" step="1"></label>
          <label class="form-field">Hours<input v-model="labourForm.hours" type="number" min="0" step="0.25" placeholder="0.00"></label>
          <label class="form-field full-field">Remarks<textarea v-model="labourForm.remarks" rows="2" maxlength="500" placeholder="Optional notes"></textarea></label>
        </div>
        <div class="dialog-actions"><button class="secondary-dialog" type="button" @click="labourDialog?.close()">Cancel</button><button class="primary dark-primary" type="submit">Add record</button></div>
      </form>
    </dialog>

    <dialog ref="contractorDialog" class="project-dialog boq-dialog" aria-labelledby="contractor-dialog-title" @click.self="contractorDialog?.close()">
      <form class="project-form" @submit.prevent="saveContractorRecord">
        <div class="dialog-heading"><div><p class="eyebrow">CONTRACTORS</p><h2 id="contractor-dialog-title">Add contractor work order</h2><p class="muted-text">Create a contractor record with scope and progress.</p></div><button class="icon-button" type="button" aria-label="Close dialog" @click="contractorDialog?.close()">×</button></div>
        <p v-if="contractorError" class="form-error" role="alert">{{ contractorError }}</p>
        <div class="form-grid">
          <label class="form-field full-field">Project<select v-model="contractorForm.projectId" required><option :value="null" disabled>Select project</option><option v-for="project in projects" :key="project.id" :value="project.id">{{ project.code }} — {{ project.name }}</option></select></label>
          <label class="form-field">Contractor name<input v-model="contractorForm.contractorName" required maxlength="120" placeholder="e.g. ABC Constructions"></label>
          <label class="form-field">Contractor mobile number<input v-model="contractorForm.mobilNo" type="tel" required maxlength="30" autocomplete="tel" placeholder="e.g. +91 98765 43210"></label>
          <label class="form-field full-field">Scope<textarea v-model="contractorForm.scope" rows="3" maxlength="500" placeholder="Work scope and deliverables"></textarea></label>
          <label class="form-field">Contract amount (₹)<input v-model="contractorForm.amount" type="number" min="0" step="0.01" placeholder="0.00"></label>
          <label class="form-field">Progress (%)<input v-model="contractorForm.progressPercent" type="number" min="0" max="100" step="1"></label>
          <label class="form-field full-field">Status<select v-model="contractorForm.state"><option value="draft">Draft</option><option value="approved">Approved</option><option value="in_progress">In progress</option><option value="completed">Completed</option><option value="closed">Closed</option><option value="cancelled">Cancelled</option></select></label>
        </div>
        <div class="dialog-actions"><button class="secondary-dialog" type="button" @click="contractorDialog?.close()">Cancel</button><button class="primary dark-primary" type="submit">Add contractor</button></div>
      </form>
    </dialog>

    <dialog ref="billingDialog" class="project-dialog boq-dialog" aria-labelledby="billing-dialog-title" @click.self="billingDialog?.close()">
      <form class="project-form" @submit.prevent="saveBillingRecord">
        <div class="dialog-heading"><div><p class="eyebrow">BILLING & PAYMENTS</p><h2 id="billing-dialog-title">Add bill / payment</h2><p class="muted-text">Record a bill and optional paid amount.</p></div><button class="icon-button" type="button" aria-label="Close dialog" @click="billingDialog?.close()">×</button></div>
        <p v-if="billingError" class="form-error" role="alert">{{ billingError }}</p>
        <div class="form-grid">
          <label class="form-field full-field">Project<select v-model="billingForm.projectId" required><option :value="null" disabled>Select project</option><option v-for="project in projects" :key="project.id" :value="project.id">{{ project.code }} — {{ project.name }}</option></select></label>
          <label class="form-field">Bill number<input v-model="billingForm.billNo" required maxlength="40" placeholder="e.g. BILL-2026-001"></label>
          <label class="form-field">Party name<input v-model="billingForm.partyName" maxlength="120" placeholder="Vendor / contractor"></label>
          <label class="form-field">Bill type<select v-model="billingForm.billType"><option value="contractor">Contractor</option><option value="vendor">Vendor</option><option value="expense">Expense</option><option value="advance">Advance</option><option value="retention">Retention</option></select></label>
          <label class="form-field">Status<select v-model="billingForm.state"><option value="draft">Draft</option><option value="submitted">Submitted</option><option value="approved">Approved</option><option value="part_paid">Part paid</option><option value="paid">Paid</option><option value="closed">Closed</option></select></label>
          <label class="form-field">Bill amount (₹)<input v-model="billingForm.amount" type="number" min="0" step="0.01" placeholder="0.00"></label>
          <label class="form-field">Paid amount (₹)<input v-model="billingForm.paidAmount" type="number" min="0" step="0.01" placeholder="0.00"></label>
        </div>
        <div class="dialog-actions"><button class="secondary-dialog" type="button" @click="billingDialog?.close()">Cancel</button><button class="primary dark-primary" type="submit">Add record</button></div>
      </form>
    </dialog>

    <dialog ref="qualityDialog" class="project-dialog boq-dialog" aria-labelledby="quality-dialog-title" @click.self="qualityDialog?.close()">
      <form class="project-form" @submit.prevent="saveQualityRecord">
        <div class="dialog-heading"><div><p class="eyebrow">QUALITY & SAFETY</p><h2 id="quality-dialog-title">Add quality / safety record</h2><p class="muted-text">Create an inspection, defect or safety observation.</p></div><button class="icon-button" type="button" aria-label="Close dialog" @click="qualityDialog?.close()">×</button></div>
        <p v-if="qualityError" class="form-error" role="alert">{{ qualityError }}</p>
        <div class="form-grid">
          <label class="form-field full-field">Project<select v-model="qualityForm.projectId" required><option :value="null" disabled>Select project</option><option v-for="project in projects" :key="project.id" :value="project.id">{{ project.code }} — {{ project.name }}</option></select></label>
          <label class="form-field">Record type<select v-model="qualityForm.recordType"><option value="inspection">Inspection</option><option value="defect">Defect</option><option value="safety_observation">Safety observation</option><option value="near_miss">Near miss</option><option value="nc">Non-conformance</option></select></label>
          <label class="form-field">Severity<select v-model="qualityForm.severity"><option value="low">Low</option><option value="medium">Medium</option><option value="high">High</option><option value="critical">Critical</option></select></label>
          <label class="form-field full-field">Title<input v-model="qualityForm.title" required maxlength="200" placeholder="e.g. Concrete strength inspection failed"></label>
          <label class="form-field">Status<select v-model="qualityForm.state"><option value="open">Open</option><option value="in_progress">In progress</option><option value="failed">Failed</option><option value="resolved">Resolved</option><option value="closed">Closed</option></select></label>
          <label class="form-field full-field">Details<textarea v-model="qualityForm.details" rows="3" maxlength="1000" placeholder="Observations, location and corrective action"></textarea></label>
        </div>
        <div class="dialog-actions"><button class="secondary-dialog" type="button" @click="qualityDialog?.close()">Cancel</button><button class="primary dark-primary" type="submit">Add record</button></div>
      </form>
    </dialog>

    <dialog ref="documentDialog" class="project-dialog boq-dialog" aria-labelledby="document-dialog-title" @click.self="documentDialog?.close()">
      <form class="project-form" @submit.prevent="saveDocumentRecord">
        <div class="dialog-heading"><div><p class="eyebrow">DOCUMENTS</p><h2 id="document-dialog-title">Add document</h2><p class="muted-text">Record a project document and revision.</p></div><button class="icon-button" type="button" aria-label="Close dialog" @click="documentDialog?.close()">×</button></div>
        <p v-if="documentError" class="form-error" role="alert">{{ documentError }}</p>
        <div class="form-grid">
          <label class="form-field full-field">Project<select v-model="documentForm.projectId" required><option :value="null" disabled>Select project</option><option v-for="project in projects" :key="project.id" :value="project.id">{{ project.code }} — {{ project.name }}</option></select></label>
          <label class="form-field">Document title<input v-model="documentForm.title" required maxlength="200" placeholder="e.g. Foundation drawing"></label>
          <label class="form-field">Category<select v-model="documentForm.category"><option value="drawing">Drawing</option><option value="contract">Contract</option><option value="permit">Permit</option><option value="report">Report</option><option value="certificate">Certificate</option><option value="other">Other</option></select></label>
          <label class="form-field">Revision<input v-model="documentForm.revision" maxlength="40" placeholder="e.g. Rev 2"></label>
          <label class="form-field">Status<select v-model="documentForm.state"><option value="draft">Draft</option><option value="submitted">Submitted</option><option value="approved">Approved</option><option value="rejected">Rejected</option><option value="archived">Archived</option></select></label>
          <label class="form-field full-field">Details<textarea v-model="documentForm.details" rows="3" maxlength="1000" placeholder="Description or notes"></textarea></label>
        </div>
        <div class="dialog-actions"><button class="secondary-dialog" type="button" @click="documentDialog?.close()">Cancel</button><button class="primary dark-primary" type="submit">Add document</button></div>
      </form>
    </dialog>

    <dialog ref="settingsDialog" class="settings-dialog" aria-labelledby="settings-dialog-title" @click.self="settingsDialog?.close()">
      <form class="settings-form" @submit.prevent="saveSettings">
        <div class="dialog-heading"><div><p class="eyebrow">PROFILE SETTINGS</p><h2 id="settings-dialog-title">Update your profile</h2><p class="muted-text">Manage your display name, email and notification preferences.</p></div><button class="icon-button" type="button" aria-label="Close dialog" @click="settingsDialog?.close()">×</button></div>
        <p v-if="settingsError" class="form-error" role="alert">{{ settingsError }}</p>
        <div class="form-grid">
          <label class="form-field">Display name<input v-model="settingsForm.displayName" required maxlength="120" placeholder="e.g. John Doe"></label>
          <label class="form-field">Email<input v-model="settingsForm.email" type="email" required maxlength="120" placeholder="e.g. john.doe@buildtrack.local"></label>
          <label class="form-field">Notifications<select v-model="settingsForm.notifications"><option value="true">Enabled</option><option value="false">Disabled</option></select></label>
        </div>
        <div class="dialog-actions"><button class="secondary-dialog" type="button" @click="settingsDialog?.close()">Cancel</button><button class="primary dark-primary" type="submit">Save changes</button></div>
      </form>
    </dialog>
  </div>
</template>

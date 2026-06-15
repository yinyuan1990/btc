<template>
  <div class="order-list">
    <a-card title="订单管理" :bordered="false">
      <!-- 筛选条件 -->
      <a-form layout="inline" :model="searchForm" class="search-form">
        <a-form-item label="订单号">
          <a-input v-model:value="searchForm.order_no" placeholder="请输入订单号" style="width: 200px" />
        </a-form-item>
        <a-form-item label="订单类型">
          <a-select v-model:value="searchForm.order_type" placeholder="全部" style="width: 120px">
            <a-select-option :value="undefined">全部</a-select-option>
            <a-select-option :value="1">买入</a-select-option>
            <a-select-option :value="2">卖出</a-select-option>
          </a-select>
        </a-form-item>
        <a-form-item label="订单状态">
          <a-select v-model:value="searchForm.status" placeholder="全部" style="width: 120px">
            <a-select-option :value="undefined">全部</a-select-option>
            <a-select-option :value="0">待匹配</a-select-option>
            <a-select-option :value="1">已锁定</a-select-option>
            <a-select-option :value="2">已付款</a-select-option>
            <a-select-option :value="3">已完成</a-select-option>
            <a-select-option :value="4">已取消</a-select-option>
            <a-select-option :value="5">仲裁中</a-select-option>
          </a-select>
        </a-form-item>
        <a-form-item>
          <a-button type="primary" @click="handleSearch">查询</a-button>
          <a-button style="margin-left: 8px" @click="handleReset">重置</a-button>
        </a-form-item>
      </a-form>

      <!-- 订单列表 -->
      <a-table
        :columns="columns"
        :data-source="orderList"
        :loading="loading"
        :pagination="pagination"
        @change="handleTableChange"
        row-key="id"
      >
        <template #bodyCell="{ column, record }">
          <template v-if="column.key === 'order_type'">
            <a-tag :color="record.order_type === 1 ? 'green' : 'blue'">
              {{ record.order_type === 1 ? '买入' : '卖出' }}
            </a-tag>
          </template>
          <template v-else-if="column.key === 'status'">
            <a-tag :color="getStatusColor(record.status)">
              {{ getStatusText(record.status) }}
            </a-tag>
          </template>
          <template v-else-if="column.key === 'action'">
            <a-space>
              <a-button type="link" size="small" @click="handleViewDetail(record)">详情</a-button>
              <a-button
                v-if="record.status === 2"
                type="link"
                size="small"
                @click="handleForceRelease(record)"
              >
                强制释放
              </a-button>
              <a-button
                v-if="record.status === 1"
                type="link"
                size="small"
                danger
                @click="handleForceCancel(record)"
              >
                强制取消
              </a-button>
            </a-space>
          </template>
        </template>
      </a-table>
    </a-card>

    <!-- 强制释放对话框 -->
    <a-modal
      v-model:open="releaseModalVisible"
      title="强制释放订单"
      @ok="handleReleaseConfirm"
    >
      <a-form :model="releaseForm" layout="vertical">
        <a-form-item label="释放原因" required>
          <a-textarea
            v-model:value="releaseForm.reason"
            :rows="4"
            placeholder="请输入释放原因"
          />
        </a-form-item>
      </a-form>
    </a-modal>
  </div>
</template>

<script setup lang="ts">
import { ref, reactive, onMounted } from 'vue'
import { message } from 'ant-design-vue'
import { getOrderList, forceRelease, forceCancel } from '@/api/order'
import type { Order } from '@/types/order'

const loading = ref(false)
const orderList = ref<Order[]>([])
const releaseModalVisible = ref(false)
const currentOrder = ref<Order | null>(null)

const searchForm = reactive({
  order_no: undefined,
  order_type: undefined,
  status: undefined,
})

const releaseForm = reactive({
  reason: '',
})

const pagination = reactive({
  current: 1,
  pageSize: 20,
  total: 0,
})

const columns = [
  { title: '订单号', dataIndex: 'order_no', key: 'order_no' },
  { title: '类型', key: 'order_type', width: 80 },
  { title: 'USDT数量', dataIndex: 'usdt_amount', key: 'usdt_amount' },
  { title: 'CNY金额', dataIndex: 'cny_amount', key: 'cny_amount' },
  { title: '价格', dataIndex: 'price', key: 'price' },
  { title: '状态', key: 'status', width: 100 },
  { title: '创建时间', dataIndex: 'created_at', key: 'created_at' },
  { title: '操作', key: 'action', width: 200 },
]

const fetchOrderList = async () => {
  loading.value = true
  try {
    const res = await getOrderList({
      page: pagination.current,
      per_page: pagination.pageSize,
      ...searchForm,
    })
    orderList.value = res.data.data
    pagination.total = res.data.total
  } catch (error) {
    message.error('获取订单列表失败')
  } finally {
    loading.value = false
  }
}

const handleSearch = () => {
  pagination.current = 1
  fetchOrderList()
}

const handleReset = () => {
  Object.assign(searchForm, {
    order_no: undefined,
    order_type: undefined,
    status: undefined,
  })
  handleSearch()
}

const handleTableChange = (pag: any) => {
  pagination.current = pag.current
  pagination.pageSize = pag.pageSize
  fetchOrderList()
}

const handleViewDetail = (record: Order) => {
  // 跳转到详情页
  window.location.href = `/order/${record.id}`
}

const handleForceRelease = (record: Order) => {
  currentOrder.value = record
  releaseModalVisible.value = true
}

const handleReleaseConfirm = async () => {
  if (!releaseForm.reason) {
    message.error('请输入释放原因')
    return
  }

  try {
    await forceRelease(currentOrder.value!.id, releaseForm.reason)
    message.success('释放成功')
    releaseModalVisible.value = false
    releaseForm.reason = ''
    fetchOrderList()
  } catch (error) {
    message.error('释放失败')
  }
}

const handleForceCancel = async (record: Order) => {
  // 类似的取消逻辑
}

const getStatusColor = (status: number) => {
  const colors: Record<number, string> = {
    0: 'default',
    1: 'processing',
    2: 'warning',
    3: 'success',
    4: 'error',
    5: 'purple',
  }
  return colors[status] || 'default'
}

const getStatusText = (status: number) => {
  const texts: Record<number, string> = {
    0: '待匹配',
    1: '已锁定',
    2: '已付款',
    3: '已完成',
    4: '已取消',
    5: '仲裁中',
  }
  return texts[status] || '未知'
}

onMounted(() => {
  fetchOrderList()
})
</script>

<style scoped>
.order-list {
  padding: 24px;
}

.search-form {
  margin-bottom: 16px;
}
</style>

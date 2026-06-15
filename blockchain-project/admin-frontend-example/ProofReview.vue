<template>
  <div class="proof-review">
    <a-card title="凭证审核" :bordered="false">
      <!-- 统计卡片 -->
      <a-row :gutter="16" style="margin-bottom: 24px">
        <a-col :span="8">
          <a-statistic title="待审核" :value="stats.pending_count" />
        </a-col>
        <a-col :span="8">
          <a-statistic title="今日已审核" :value="stats.approved_count" />
        </a-col>
        <a-col :span="8">
          <a-statistic title="今日拒绝" :value="stats.rejected_count" />
        </a-col>
      </a-row>

      <!-- 待审核列表 -->
      <a-list
        :data-source="proofList"
        :loading="loading"
        item-layout="vertical"
      >
        <template #renderItem="{ item }">
          <a-list-item>
            <a-list-item-meta>
              <template #title>
                <a-space>
                  <span>订单号: {{ item.order.order_no }}</span>
                  <a-tag :color="item.order.order_type === 1 ? 'green' : 'blue'">
                    {{ item.order.order_type === 1 ? '买入' : '卖出' }}
                  </a-tag>
                  <span>金额: ¥{{ item.order.cny_amount }}</span>
                </a-space>
              </template>
              <template #description>
                <div>
                  <p>上传者: {{ item.uploader.username }} ({{ item.uploader.phone }})</p>
                  <p>上传时间: {{ item.created_at }}</p>
                  <p>等待时长: {{ getWaitingTime(item.created_at) }}</p>
                </div>
              </template>
            </a-list-item-meta>

            <!-- 凭证图片 -->
            <div class="proof-images">
              <a-image
                v-if="item.file_type === 'image'"
                :src="item.file_url"
                :width="200"
                :preview="true"
              />
              <video
                v-else-if="item.file_type === 'video'"
                :src="item.file_url"
                controls
                style="width: 200px"
              />
            </div>

            <!-- 操作按钮 -->
            <template #actions>
              <a-button type="primary" @click="handleApprove(item)">
                审核通过
              </a-button>
              <a-button danger @click="handleReject(item)">
                审核拒绝
              </a-button>
              <a-button @click="handleViewOrder(item.order)">
                查看订单
              </a-button>
            </template>
          </a-list-item>
        </template>
      </a-list>

      <!-- 分页 -->
      <a-pagination
        v-model:current="pagination.current"
        v-model:page-size="pagination.pageSize"
        :total="pagination.total"
        show-size-changer
        @change="fetchProofList"
        style="margin-top: 16px; text-align: right"
      />
    </a-card>

    <!-- 拒绝原因对话框 -->
    <a-modal
      v-model:open="rejectModalVisible"
      title="审核拒绝"
      @ok="handleRejectConfirm"
    >
      <a-form :model="rejectForm" layout="vertical">
        <a-form-item label="拒绝原因" required>
          <a-textarea
            v-model:value="rejectForm.reason"
            :rows="4"
            placeholder="请输入拒绝原因"
          />
        </a-form-item>
      </a-form>
    </a-modal>
  </div>
</template>

<script setup lang="ts">
import { ref, reactive, onMounted } from 'vue'
import { message, Modal } from 'ant-design-vue'
import { getPendingProofs, reviewProof, getProofStats } from '@/api/proof'
import dayjs from 'dayjs'
import relativeTime from 'dayjs/plugin/relativeTime'
import 'dayjs/locale/zh-cn'

dayjs.extend(relativeTime)
dayjs.locale('zh-cn')

const loading = ref(false)
const proofList = ref<any[]>([])
const rejectModalVisible = ref(false)
const currentProof = ref<any>(null)

const stats = reactive({
  pending_count: 0,
  approved_count: 0,
  rejected_count: 0,
})

const rejectForm = reactive({
  reason: '',
})

const pagination = reactive({
  current: 1,
  pageSize: 10,
  total: 0,
})

const fetchProofList = async () => {
  loading.value = true
  try {
    const res = await getPendingProofs({
      page: pagination.current,
      per_page: pagination.pageSize,
    })
    proofList.value = res.data.data
    pagination.total = res.data.total
  } catch (error) {
    message.error('获取凭证列表失败')
  } finally {
    loading.value = false
  }
}

const fetchStats = async () => {
  try {
    const res = await getProofStats()
    Object.assign(stats, res.data)
  } catch (error) {
    console.error('获取统计失败', error)
  }
}

const handleApprove = (proof: any) => {
  Modal.confirm({
    title: '确认审核通过？',
    content: '审核通过后将自动释放订单',
    onOk: async () => {
      try {
        await reviewProof(proof.id, {
          approved: true,
        })
        message.success('审核通过')
        fetchProofList()
        fetchStats()
      } catch (error) {
        message.error('审核失败')
      }
    },
  })
}

const handleReject = (proof: any) => {
  currentProof.value = proof
  rejectModalVisible.value = true
}

const handleRejectConfirm = async () => {
  if (!rejectForm.reason) {
    message.error('请输入拒绝原因')
    return
  }

  try {
    await reviewProof(currentProof.value.id, {
      approved: false,
      reason: rejectForm.reason,
    })
    message.success('已拒绝')
    rejectModalVisible.value = false
    rejectForm.reason = ''
    fetchProofList()
    fetchStats()
  } catch (error) {
    message.error('操作失败')
  }
}

const handleViewOrder = (order: any) => {
  window.location.href = `/order/${order.id}`
}

const getWaitingTime = (createdAt: string) => {
  return dayjs(createdAt).fromNow()
}

onMounted(() => {
  fetchProofList()
  fetchStats()
})
</script>

<style scoped>
.proof-review {
  padding: 24px;
}

.proof-images {
  margin: 16px 0;
}
</style>

import { useState } from 'react';
import { Table, Card, Button, Tag, Space, Input, Modal, InputNumber, message, Descriptions, Tabs } from 'antd';
import { SearchOutlined, DollarOutlined, EyeOutlined } from '@ant-design/icons';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import request from '@/lib/request';

interface CommissionSummary {
  id: number;
  merchant_id: number;
  user_id: number;
  username: string;
  phone: string;
  total_earned: string;
  total_paid: string;
  unpaid: string;
  updated_at: string;
}

interface CommissionLog {
  id: number;
  order_id: number | null;
  order_no: string | null;
  amount: string;
  type: 'earn' | 'pay';
  remark: string;
  created_at: string;
}

const fetchSummary = (params: any) =>
  request.get('/admin/ga-commission/summary', { params }).then((r: any) => r.data);

const fetchDetail = (merchantId: number, params: any) =>
  request.get(`/admin/ga-commission/${merchantId}/detail`, { params }).then((r: any) => r.data);

export default function GaCommission() {
  const queryClient = useQueryClient();
  const [keyword, setKeyword] = useState('');
  const [page, setPage] = useState(1);

  const [detailModal, setDetailModal] = useState<{ open: boolean; merchantId: number; username: string }>({
    open: false, merchantId: 0, username: '',
  });
  const [detailPage, setDetailPage] = useState(1);
  const [detailType, setDetailType] = useState<string | undefined>(undefined);

  const [payModal, setPayModal] = useState<{ open: boolean; merchantId: number; username: string; maxAmount: string }>({
    open: false, merchantId: 0, username: '', maxAmount: '0',
  });
  const [payAmount, setPayAmount] = useState<number | null>(null);
  const [payRemark, setPayRemark] = useState('');

  const { data: summaryData, isLoading } = useQuery({
    queryKey: ['ga-commission-summary', keyword, page],
    queryFn: () => fetchSummary({ keyword, page, per_page: 20 }),
  });

  const { data: detailData, isLoading: detailLoading } = useQuery({
    queryKey: ['ga-commission-detail', detailModal.merchantId, detailPage, detailType],
    queryFn: () => fetchDetail(detailModal.merchantId, { page: detailPage, per_page: 15, type: detailType }),
    enabled: detailModal.open && detailModal.merchantId > 0,
  });

  const payMutation = useMutation({
    mutationFn: (data: any) => request.post('/admin/ga-commission/pay', data),
    onSuccess: () => {
      message.success('发放成功');
      setPayModal({ open: false, merchantId: 0, username: '', maxAmount: '0' });
      setPayAmount(null);
      setPayRemark('');
      queryClient.invalidateQueries({ queryKey: ['ga-commission-summary'] });
      queryClient.invalidateQueries({ queryKey: ['ga-commission-detail'] });
    },
    onError: (err: any) => {
      message.error(err?.response?.data?.message || '发放失败');
    },
  });

  const summaryColumns = [
    { title: '总代理', dataIndex: 'username', width: 120 },
    { title: '手机', dataIndex: 'phone', width: 120 },
    {
      title: '累计佣金(U)',
      dataIndex: 'total_earned',
      width: 130,
      render: (v: string) => <span style={{ fontWeight: 500 }}>{Number(v).toFixed(4)}</span>,
    },
    {
      title: '已发放(U)',
      dataIndex: 'total_paid',
      width: 120,
      render: (v: string) => <span style={{ color: '#52c41a' }}>{Number(v).toFixed(4)}</span>,
    },
    {
      title: '待发放(U)',
      dataIndex: 'unpaid',
      width: 130,
      render: (v: string) => (
        <span style={{ fontWeight: 600, color: Number(v) > 0 ? '#cf1322' : '#999' }}>
          {Number(v).toFixed(4)}
        </span>
      ),
    },
    { title: '最后更新', dataIndex: 'updated_at', width: 160 },
    {
      title: '操作',
      width: 180,
      render: (_: any, r: CommissionSummary) => (
        <Space>
          <Button
            size="small"
            icon={<EyeOutlined />}
            onClick={() => {
              setDetailModal({ open: true, merchantId: r.merchant_id, username: r.username });
              setDetailPage(1);
              setDetailType(undefined);
            }}
          >
            明细
          </Button>
          <Button
            size="small"
            type="primary"
            icon={<DollarOutlined />}
            disabled={Number(r.unpaid) <= 0}
            onClick={() => {
              setPayModal({ open: true, merchantId: r.merchant_id, username: r.username, maxAmount: r.unpaid });
              setPayAmount(null);
              setPayRemark('');
            }}
          >
            发放
          </Button>
        </Space>
      ),
    },
  ];

  const detailColumns = [
    {
      title: '类型',
      dataIndex: 'type',
      width: 80,
      render: (v: string) => (
        <Tag color={v === 'earn' ? 'blue' : 'green'}>{v === 'earn' ? '产生' : '发放'}</Tag>
      ),
    },
    {
      title: '金额(U)',
      dataIndex: 'amount',
      width: 120,
      render: (v: string, r: CommissionLog) => (
        <span style={{ fontWeight: 500, color: r.type === 'pay' ? '#52c41a' : '#1890ff' }}>
          {r.type === 'pay' ? '-' : '+'}{Number(v).toFixed(6)}
        </span>
      ),
    },
    { title: '订单号', dataIndex: 'order_no', width: 200, render: (v: string | null) => v || '-' },
    { title: '备注', dataIndex: 'remark', ellipsis: true },
    { title: '时间', dataIndex: 'created_at', width: 160 },
  ];

  return (
    <div style={{ padding: 24 }}>
      <Card title="总代理佣金管理" extra={
        <Space>
          <Input
            placeholder="搜索总代理账号/手机"
            prefix={<SearchOutlined />}
            value={keyword}
            onChange={(e) => { setKeyword(e.target.value); setPage(1); }}
            style={{ width: 240 }}
            allowClear
          />
        </Space>
      }>
        <Table
          columns={summaryColumns}
          dataSource={summaryData?.list || []}
          rowKey="id"
          loading={isLoading}
          pagination={{
            current: page,
            pageSize: 20,
            total: summaryData?.total || 0,
            showTotal: (t) => `共 ${t} 条`,
            onChange: setPage,
          }}
          scroll={{ x: 960 }}
          sticky={{ offsetScroll: 0 }}
        />
      </Card>

      <Modal
        title={`佣金明细 - ${detailModal.username}`}
        open={detailModal.open}
        onCancel={() => setDetailModal({ open: false, merchantId: 0, username: '' })}
        footer={null}
        width={800}
      >
        {detailData?.summary && (
          <Descriptions size="small" bordered column={3} style={{ marginBottom: 16 }}>
            <Descriptions.Item label="累计佣金">{Number(detailData.summary.total_earned).toFixed(4)} U</Descriptions.Item>
            <Descriptions.Item label="已发放">{Number(detailData.summary.total_paid).toFixed(4)} U</Descriptions.Item>
            <Descriptions.Item label="待发放">
              <span style={{ color: '#cf1322', fontWeight: 600 }}>
                {Number(detailData.summary.unpaid).toFixed(4)} U
              </span>
            </Descriptions.Item>
          </Descriptions>
        )}

        <Tabs
          activeKey={detailType || 'all'}
          onChange={(k) => { setDetailType(k === 'all' ? undefined : k); setDetailPage(1); }}
          items={[
            { key: 'all', label: '全部' },
            { key: 'earn', label: '产生' },
            { key: 'pay', label: '发放' },
          ]}
          style={{ marginBottom: 8 }}
        />

        <Table
          columns={detailColumns}
          dataSource={detailData?.list || []}
          rowKey="id"
          loading={detailLoading}
          size="small"
          pagination={{
            current: detailPage,
            pageSize: 15,
            total: detailData?.total || 0,
            showTotal: (t) => `共 ${t} 条`,
            onChange: setDetailPage,
          }}
        />
      </Modal>

      <Modal
        title={`发放佣金 - ${payModal.username}`}
        open={payModal.open}
        onCancel={() => setPayModal({ open: false, merchantId: 0, username: '', maxAmount: '0' })}
        onOk={() => {
          if (!payAmount || payAmount <= 0) {
            message.warning('请输入发放金额');
            return;
          }
          payMutation.mutate({
            merchant_id: payModal.merchantId,
            amount: payAmount,
            remark: payRemark || '后台手动发放',
          });
        }}
        confirmLoading={payMutation.isPending}
        okText="确认发放"
      >
        <div style={{ marginBottom: 16 }}>
          <span>待发放余额：</span>
          <span style={{ color: '#cf1322', fontWeight: 600, fontSize: 16 }}>
            {Number(payModal.maxAmount).toFixed(4)} U
          </span>
        </div>
        <div style={{ marginBottom: 12 }}>
          <div style={{ marginBottom: 4 }}>发放金额 (USDT)：</div>
          <InputNumber
            style={{ width: '100%' }}
            min={0.000001}
            max={Number(payModal.maxAmount)}
            precision={6}
            value={payAmount}
            onChange={(v) => setPayAmount(v)}
            placeholder="输入发放金额"
          />
          <Button
            type="link"
            size="small"
            onClick={() => setPayAmount(Number(payModal.maxAmount))}
            style={{ padding: 0, marginTop: 4 }}
          >
            全部发放
          </Button>
        </div>
        <div>
          <div style={{ marginBottom: 4 }}>备注：</div>
          <Input.TextArea
            rows={2}
            value={payRemark}
            onChange={(e) => setPayRemark(e.target.value)}
            placeholder="发放备注（可选）"
          />
        </div>
      </Modal>
    </div>
  );
}

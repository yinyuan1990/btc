import { useState } from 'react';
import { Card, InputNumber, Button, Table, Tag, Statistic, Space, Modal, message, Descriptions } from 'antd';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import request from '@/lib/request';

const STATUS_MAP: Record<number, { text: string; color: string }> = {
  0: { text: '待审核', color: 'orange' },
  1: { text: '已通过', color: 'blue' },
  2: { text: '已驳回', color: 'red' },
  3: { text: '转账中', color: 'processing' },
  4: { text: '已完成', color: 'green' },
  5: { text: '转账失败', color: 'red' },
};

export default function Withdraw() {
  const queryClient = useQueryClient();
  const [amount, setAmount] = useState<number | null>(null);
  const [page, setPage] = useState(1);

  const { data, isLoading } = useQuery({
    queryKey: ['forex-withdrawals', page],
    queryFn: () => request.get('/withdrawals', { params: { page, per_page: 20 } }),
  });

  const d = (data as any)?.data || {};
  const list = d.list || [];
  const poolBalance = Number(d.pool_balance || 0);
  const withdrawFee = Number(d.withdraw_fee || 1);
  const walletAddress = d.wallet_address || '';

  const submitMutation = useMutation({
    mutationFn: (amt: number) => request.post('/withdraw', { amount: amt }),
    onSuccess: () => {
      message.success('提现申请已提交，等待审核');
      setAmount(null);
      queryClient.invalidateQueries({ queryKey: ['forex-withdrawals'] });
    },
  });

  const handleSubmit = () => {
    if (!amount || amount <= withdrawFee) {
      message.warning(`提现金额必须大于手续费 ${withdrawFee} USDT`);
      return;
    }
    if (amount > poolBalance) {
      message.warning('余额不足');
      return;
    }
    if (!walletAddress) {
      message.warning('请先在「收款地址」页面设置收款地址');
      return;
    }
    const actualAmount = (amount - withdrawFee).toFixed(6);
    Modal.confirm({
      title: '确认提现',
      content: (
        <Descriptions column={1} size="small" style={{ marginTop: 12 }}>
          <Descriptions.Item label="提现金额">{amount} USDT</Descriptions.Item>
          <Descriptions.Item label="手续费">{withdrawFee} USDT</Descriptions.Item>
          <Descriptions.Item label="实际到账"><strong style={{ color: '#52c41a', fontSize: 16 }}>{actualAmount} USDT</strong></Descriptions.Item>
          <Descriptions.Item label="到账地址"><code style={{ fontSize: 12 }}>{walletAddress}</code></Descriptions.Item>
        </Descriptions>
      ),
      okText: '确认提现',
      onOk: () => submitMutation.mutateAsync(amount),
    });
  };

  const columns = [
    { title: 'ID', dataIndex: 'id', width: 60 },
    { title: '金额', dataIndex: 'amount', render: (v: string) => `${Number(v).toFixed(2)} USDT` },
    { title: '手续费', dataIndex: 'fee', render: (v: string) => `${Number(v).toFixed(2)} USDT` },
    { title: '实际到账', dataIndex: 'actual_amount', render: (v: string) => <strong style={{ color: '#52c41a' }}>{Number(v).toFixed(2)} USDT</strong> },
    { title: '到账地址', dataIndex: 'to_address', ellipsis: true, render: (v: string) => <code style={{ fontSize: 12 }}>{v}</code> },
    {
      title: '状态', dataIndex: 'status', width: 100,
      render: (v: number) => {
        const s = STATUS_MAP[v] || { text: '未知', color: 'default' };
        return <Tag color={s.color}>{s.text}</Tag>;
      },
    },
    { title: 'TxHash', dataIndex: 'tx_hash', ellipsis: true, render: (v: string) => v ? (
      <a href={`https://tronscan.org/#/transaction/${v}`} target="_blank" rel="noreferrer" style={{ fontSize: 12 }}>{v.slice(0, 12)}...</a>
    ) : '-' },
    { title: '备注', dataIndex: 'admin_remark', ellipsis: true, render: (v: string) => v || '-' },
    { title: '申请时间', dataIndex: 'created_at', width: 170 },
    { title: '完成时间', dataIndex: 'completed_at', width: 170, render: (v: string) => v || '-' },
  ];

  return (
    <div>
      <h2 style={{ marginBottom: 24 }}>提现</h2>

      <Card style={{ marginBottom: 16 }}>
        <Space size="large" wrap>
          <Statistic title="外汇池余额" value={poolBalance} suffix="USDT" precision={2} />
          <Statistic title="提现手续费" value={withdrawFee} suffix="USDT" precision={2} />
          <Statistic title="收款地址" value={walletAddress || '未设置'} valueStyle={{ fontSize: 14, fontFamily: 'monospace' }} />
        </Space>
      </Card>

      <Card title="发起提现" style={{ marginBottom: 16 }}>
        <Space align="end">
          <div>
            <div style={{ marginBottom: 4, fontSize: 13, color: '#666' }}>提现金额 (USDT)</div>
            <InputNumber
              value={amount}
              onChange={(v) => setAmount(v)}
              min={withdrawFee + 0.01}
              max={poolBalance}
              style={{ width: 200 }}
              placeholder={`最少 ${(withdrawFee + 0.01).toFixed(2)}`}
              addonAfter="USDT"
            />
          </div>
          <Button type="primary" onClick={() => { if (poolBalance > 0) setAmount(Math.floor(poolBalance * 100) / 100); }}>
            全部
          </Button>
          <Button type="primary" onClick={handleSubmit} loading={submitMutation.isPending} disabled={!amount}>
            提交提现
          </Button>
        </Space>
        {amount && amount > withdrawFee && (
          <div style={{ marginTop: 8, color: '#52c41a' }}>
            实际到账: <strong>{(amount - withdrawFee).toFixed(6)} USDT</strong>
          </div>
        )}
      </Card>

      <Card title="提现记录">
        <Table
          rowKey="id"
          columns={columns}
          dataSource={list}
          loading={isLoading}
          scroll={{ x: 1400 }}
          pagination={{
            current: page,
            pageSize: 20,
            total: d.total || 0,
            onChange: (p) => setPage(p),
            showTotal: (t: number) => `共 ${t} 条`,
          }}
        />
      </Card>
    </div>
  );
}

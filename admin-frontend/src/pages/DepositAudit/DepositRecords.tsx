import { useState } from 'react';
import { Card, Table, Tag, Space, Button, Modal, message, Select, Descriptions, Alert, Popconfirm, Tooltip } from 'antd';
import { CheckCircleOutlined, CloseCircleOutlined, SafetyCertificateOutlined, ExclamationCircleOutlined } from '@ant-design/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { getDepositRecords, reviewDepositRecord, verifyDepositRecord, type DepositRecord } from '@/api/depositAudit';
import dayjs from 'dayjs';

export default function DepositRecords() {
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [status, setStatus] = useState<string | undefined>();
  const [current, setCurrent] = useState<DepositRecord | null>(null);
  const [detailOpen, setDetailOpen] = useState(false);

  const { data, isLoading } = useQuery({
    queryKey: ['deposit-records', page, pageSize, status],
    queryFn: () => getDepositRecords({ page, page_size: pageSize, status }),
  });

  const reviewMutation = useMutation({
    mutationFn: ({ id, approve }: { id: number; approve: boolean }) =>
      reviewDepositRecord(id, { approve }),
    onSuccess: () => {
      message.success('审核完成');
      queryClient.invalidateQueries({ queryKey: ['deposit-records'] });
      setDetailOpen(false);
      setCurrent(null);
    },
    onError: (err: any) => {
      message.error(err?.message || '审核失败');
    },
  });

  const verifyMutation = useMutation({
    mutationFn: (id: number) => verifyDepositRecord(id),
    onSuccess: (res: any) => {
      const d = res?.data;
      if (d?.verified) {
        message.success('链上验证通过');
      } else {
        message.warning('链上验证未通过: ' + (d?.error || ''));
      }
      queryClient.invalidateQueries({ queryKey: ['deposit-records'] });
    },
    onError: (err: any) => {
      message.error(err?.message || '验证失败');
    },
  });

  const statusTag = (s: string) => {
    const map: Record<string, { color: string; text: string }> = {
      pending: { color: 'warning', text: '待审核' },
      confirmed: { color: 'success', text: '已通过' },
      failed: { color: 'error', text: '已拒绝' },
    };
    const v = map[s] || { color: 'default', text: s };
    return <Tag color={v.color}>{v.text}</Tag>;
  };

  const chainTag = (chain: string) => {
    const c = (chain || '').toUpperCase();
    if (c === 'TRC20' || c === 'TRON') return <Tag color="green">TRC20</Tag>;
    if (c === 'BSC' || c === 'BEP20') return <Tag color="gold">{c}</Tag>;
    return <Tag>{chain || '-'}</Tag>;
  };

  const verifiedTag = (record: DepositRecord) => {
    if (record.chain_verified === 1) return <Tag icon={<CheckCircleOutlined />} color="success">已验证</Tag>;
    if (record.chain_verified === 0) return <Tag icon={<CloseCircleOutlined />} color="error">验证失败</Tag>;
    return <Tag color="default">未验证</Tag>;
  };

  const columns = [
    { title: 'ID', dataIndex: 'id', width: 60 },
    { title: '用户ID', dataIndex: 'user_id', width: 80 },
    { title: '链', dataIndex: 'chain', width: 80, render: (c: string) => chainTag(c) },
    { title: '金额(USDT)', dataIndex: 'amount', width: 120, render: (v: string) => <strong>{v}</strong> },
    {
      title: 'TX Hash',
      dataIndex: 'tx_hash',
      width: 180,
      ellipsis: true,
      render: (tx: string) => tx ? (
        <Tooltip title={tx}>
          <a href={`https://tronscan.org/#/transaction/${tx}`} target="_blank" rel="noreferrer"
            style={{ fontFamily: 'monospace', fontSize: 12 }}>
            {tx.slice(0, 8)}...{tx.slice(-6)}
          </a>
        </Tooltip>
      ) : <Tag color="red">未提供</Tag>,
    },
    {
      title: '链上验证',
      width: 100,
      render: (_: any, r: DepositRecord) => verifiedTag(r),
    },
    { title: '状态', dataIndex: 'status', width: 90, render: (s: string) => statusTag(s) },
    { title: '创建时间', dataIndex: 'created_at', width: 160, render: (t: string) => dayjs(t).format('YYYY-MM-DD HH:mm') },
    {
      title: '操作',
      width: 200,
      render: (_: any, r: DepositRecord) => (
        <Space>
          <Button size="small" onClick={() => { setCurrent(r); setDetailOpen(true); }}>
            详情
          </Button>
          {r.status === 'pending' && r.tx_hash && (
            <Button
              size="small"
              type="dashed"
              icon={<SafetyCertificateOutlined />}
              loading={verifyMutation.isPending}
              onClick={() => verifyMutation.mutate(r.id)}
            >
              验证
            </Button>
          )}
        </Space>
      ),
    },
  ];

  return (
    <div>
      <h1 style={{ marginBottom: 24 }}>保证金充值审核</h1>
      <Card>
        <Space style={{ marginBottom: 16 }}>
          <Select
            placeholder="状态"
            allowClear
            style={{ width: 160 }}
            onChange={setStatus}
            options={[
              { label: '待审核', value: 'pending' },
              { label: '已通过', value: 'confirmed' },
              { label: '已拒绝', value: 'failed' },
            ]}
          />
        </Space>
        <Table
          columns={columns}
          dataSource={data?.data?.list || []}
          rowKey="id"
          loading={isLoading}
          scroll={{ x: 1200 }}
          sticky={{ offsetScroll: 0 }}
          pagination={{
            current: page,
            pageSize,
            total: data?.data?.total || 0,
            showSizeChanger: true,
            onChange: (p, ps) => { setPage(p); setPageSize(ps); },
          }}
        />
      </Card>

      {/* 详情+审核弹窗 */}
      <Modal
        title="充值记录详情"
        open={detailOpen}
        onCancel={() => { setDetailOpen(false); setCurrent(null); }}
        width={640}
        footer={current?.status === 'pending' ? (
          <Space>
            <Popconfirm
              title="确认拒绝此充值申请？"
              onConfirm={() => current && reviewMutation.mutate({ id: current.id, approve: false })}
            >
              <Button danger loading={reviewMutation.isPending}>拒绝</Button>
            </Popconfirm>

            {current?.chain_verified === 1 ? (
              <Popconfirm
                title="链上已验证通过，确认审核通过？"
                onConfirm={() => current && reviewMutation.mutate({ id: current.id, approve: true })}
              >
                <Button type="primary" icon={<CheckCircleOutlined />} loading={reviewMutation.isPending}>
                  审核通过
                </Button>
              </Popconfirm>
            ) : (
              <Tooltip title={!current?.tx_hash ? '承兑商未提供交易哈希，无法验证' : '请先完成链上验证'}>
                <Space>
                  <Button
                    type="primary"
                    icon={<SafetyCertificateOutlined />}
                    loading={verifyMutation.isPending}
                    disabled={!current?.tx_hash}
                    onClick={() => current && verifyMutation.mutate(current.id)}
                  >
                    链上验证
                  </Button>
                  <Button type="primary" disabled>
                    审核通过（需先验证）
                  </Button>
                </Space>
              </Tooltip>
            )}
          </Space>
        ) : null}
      >
        {current && (
          <div>
            <Descriptions column={2} bordered size="small">
              <Descriptions.Item label="记录ID">{current.id}</Descriptions.Item>
              <Descriptions.Item label="用户ID">{current.user_id}</Descriptions.Item>
              <Descriptions.Item label="链">{chainTag(current.chain)}</Descriptions.Item>
              <Descriptions.Item label="金额">
                <strong style={{ fontSize: 16 }}>{current.amount} USDT</strong>
              </Descriptions.Item>
              <Descriptions.Item label="状态" span={2}>{statusTag(current.status)}</Descriptions.Item>
              <Descriptions.Item label="交易哈希(TX)" span={2}>
                {current.tx_hash ? (
                  <a
                    href={`https://tronscan.org/#/transaction/${current.tx_hash}`}
                    target="_blank"
                    rel="noreferrer"
                    style={{ fontFamily: 'monospace', fontSize: 12, wordBreak: 'break-all' }}
                  >
                    {current.tx_hash}
                  </a>
                ) : (
                  <Tag color="red">未提供 — 承兑商未填写交易哈希</Tag>
                )}
              </Descriptions.Item>
              <Descriptions.Item label="来源地址" span={2}>
                <span style={{ fontFamily: 'monospace', fontSize: 12, wordBreak: 'break-all' }}>
                  {current.from_address || '-'}
                </span>
              </Descriptions.Item>
              <Descriptions.Item label="目标地址" span={2}>
                <span style={{ fontFamily: 'monospace', fontSize: 12, wordBreak: 'break-all' }}>
                  {current.to_address || '-'}
                </span>
              </Descriptions.Item>
              <Descriptions.Item label="链上验证" span={2}>
                {verifiedTag(current)}
                {current.chain_verify_result && (() => {
                  try {
                    const r = JSON.parse(current.chain_verify_result!);
                    if (r.error) return <span style={{ marginLeft: 8, color: '#cf1322' }}>{r.error}</span>;
                    if (r.verified) return <span style={{ marginLeft: 8, color: '#389e0d' }}>金额: {r.amount} USDT, 来源: {r.from}</span>;
                  } catch { /* ignore */ }
                  return null;
                })()}
              </Descriptions.Item>
              <Descriptions.Item label="创建时间">{dayjs(current.created_at).format('YYYY-MM-DD HH:mm:ss')}</Descriptions.Item>
              <Descriptions.Item label="审核时间">{current.confirmed_at ? dayjs(current.confirmed_at).format('YYYY-MM-DD HH:mm:ss') : '-'}</Descriptions.Item>
            </Descriptions>

            {current.status === 'pending' && !current.tx_hash && (
              <Alert
                type="error"
                showIcon
                icon={<ExclamationCircleOutlined />}
                message="承兑商未提供交易哈希"
                description="无法进行链上验证。建议拒绝并要求承兑商先完成转账后重新提交。"
                style={{ marginTop: 16 }}
              />
            )}

            {current.status === 'pending' && current.tx_hash && current.chain_verified !== 1 && (
              <Alert
                type="warning"
                showIcon
                message="请先点击「链上验证」确认交易真实性"
                description="验证将自动核对：交易是否成功、收款地址是否为平台地址、金额是否匹配"
                style={{ marginTop: 16 }}
              />
            )}
          </div>
        )}
      </Modal>
    </div>
  );
}

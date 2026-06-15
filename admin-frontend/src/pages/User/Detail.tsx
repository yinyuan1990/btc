import { useParams } from 'react-router-dom';
import { Card, Descriptions, Tag, Tabs, Table, Image, Spin } from 'antd';
import { useQuery } from '@tanstack/react-query';
import { getUserDetail } from '@/api/user';
import { getUserLogs } from '@/api/log';
import { useState } from 'react';

export default function UserDetail() {
  const { id } = useParams<{ id: string }>();
  const [logPage, setLogPage] = useState(1);
  const [logPageSize, setLogPageSize] = useState(10);

  const { data, isLoading } = useQuery({
    queryKey: ['user-detail', id],
    queryFn: () => getUserDetail(Number(id)),
    enabled: !!id,
  });

  const { data: logsData, isLoading: logsLoading } = useQuery({
    queryKey: ['user-logs', id, logPage, logPageSize],
    queryFn: () => getUserLogs({ user_id: Number(id), page: logPage, page_size: logPageSize }),
    enabled: !!id,
  });

  if (isLoading) {
    return (
      <div style={{ textAlign: 'center', padding: 50 }}>
        <Spin size="large" />
      </div>
    );
  }

  const user = data?.data;

  const orderColumns = [
    { title: '订单号', dataIndex: 'order_no', key: 'order_no' },
    { title: '交易金额', dataIndex: 'amount', key: 'amount' },
    { title: '订单状态', dataIndex: 'status', key: 'status' },
    { title: '创建时间', dataIndex: 'created_at', key: 'created_at' },
  ];

  const logColumns = [
    { title: '日志ID', dataIndex: 'id', key: 'id', width: 80 },
    { title: '操作人', dataIndex: 'admin_name', key: 'admin_name', width: 120 },
    {
      title: '操作类型',
      dataIndex: 'type',
      key: 'type',
      width: 120,
      render: (type: string) => {
        const typeMap: Record<string, { text: string; color: string }> = {
          user_freeze: { text: '冻结用户', color: 'red' },
          user_unfreeze: { text: '解封用户', color: 'green' },
          kyc_approve: { text: 'KYC通过', color: 'success' },
          kyc_reject: { text: 'KYC拒绝', color: 'error' },
          merchant_approve: { text: '承兑商通过', color: 'success' },
          merchant_reject: { text: '承兑商拒绝', color: 'error' },
        };
        const t = typeMap[type] || { text: type, color: 'default' };
        return <Tag color={t.color}>{t.text}</Tag>;
      },
    },
    { title: '操作内容', dataIndex: 'content', key: 'content', ellipsis: true },
    { title: 'IP地址', dataIndex: 'ip', key: 'ip', width: 140 },
    { title: '操作时间', dataIndex: 'created_at', key: 'created_at', width: 160 },
  ];

  return (
    <div>
      <Card title="用户详情" style={{ marginBottom: 16 }}>
        <Descriptions column={2} bordered>
          <Descriptions.Item label="用户ID">{user?.user_id}</Descriptions.Item>
          <Descriptions.Item label="昵称">{user?.nickname}</Descriptions.Item>
          <Descriptions.Item label="手机号">{user?.phone}</Descriptions.Item>
          <Descriptions.Item label="邮箱">{user?.email || '-'}</Descriptions.Item>
          <Descriptions.Item label="注册方式">
            <Tag color={user?.account_type === 2 ? 'purple' : 'cyan'}>
              {user?.account_type === 2 ? '邮箱注册' : '手机注册'}
            </Tag>
          </Descriptions.Item>
          <Descriptions.Item label="用户类型">
            <Tag color={user?.is_merchant ? 'blue' : 'default'}>
              {user?.is_merchant ? '承兑商' : '会员'}
            </Tag>
          </Descriptions.Item>
          <Descriptions.Item label="KYC状态">
            {(() => {
              const m: Record<number, { text: string; color: string }> = {
                0: { text: '未认证', color: 'default' },
                1: { text: '审核中', color: 'processing' },
                2: { text: '已认证', color: 'success' },
                3: { text: '已驳回', color: 'error' },
              };
              const s = m[user?.kyc_status] || m[0];
              return <Tag color={s.color}>{s.text}</Tag>;
            })()}
          </Descriptions.Item>
          <Descriptions.Item label="账号状态">
            <Tag color={user?.status === 1 ? 'success' : 'error'}>
              {user?.status === 1 ? '正常' : '冻结'}
            </Tag>
          </Descriptions.Item>
          <Descriptions.Item label="注册时间">{user?.created_at}</Descriptions.Item>
          <Descriptions.Item label="最后登录">{user?.last_login_time || '-'}</Descriptions.Item>
          <Descriptions.Item label="最后登录IP">{user?.last_login_ip || '-'}</Descriptions.Item>
        </Descriptions>
      </Card>

      <Card title="资产信息" style={{ marginBottom: 16 }}>
        <Descriptions column={2} bordered>
          <Descriptions.Item label="USDT余额">{user?.usdt_balance} USDT</Descriptions.Item>
          <Descriptions.Item label="冻结USDT">{user?.frozen_usdt} USDT</Descriptions.Item>
          <Descriptions.Item label="CNY余额">¥{user?.cny_balance}</Descriptions.Item>
          <Descriptions.Item label="冻结CNY">¥{user?.frozen_cny}</Descriptions.Item>
          {user?.is_merchant && (
            <>
              <Descriptions.Item label="保证金余额">{user?.deposit_balance} USDT</Descriptions.Item>
              <Descriptions.Item label="冻结保证金">{user?.frozen_deposit} USDT</Descriptions.Item>
            </>
          )}
        </Descriptions>
      </Card>

      {user?.kyc_status > 0 && (
        <Card title="KYC信息" style={{ marginBottom: 16 }}>
          <Descriptions column={2} bordered>
            <Descriptions.Item label="真实姓名">{user?.kyc_real_name}</Descriptions.Item>
            <Descriptions.Item label="身份证号">{user?.kyc_id_card}</Descriptions.Item>
            <Descriptions.Item label="提交时间">{user?.kyc_created_at}</Descriptions.Item>
            <Descriptions.Item label="驳回原因">{user?.kyc_reason || '-'}</Descriptions.Item>
          </Descriptions>
          <div style={{ marginTop: 16 }}>
            <p style={{ marginBottom: 8 }}>身份证照片：</p>
            <Image.PreviewGroup>
              {user?.kyc_id_card_front && <Image width={200} src={user?.kyc_id_card_front} />}
              {user?.kyc_id_card_back && <Image width={200} src={user?.kyc_id_card_back} style={{ marginLeft: 16 }} />}
              {user?.kyc_id_card_hand && <Image width={200} src={user?.kyc_id_card_hand} style={{ marginLeft: 16 }} />}
            </Image.PreviewGroup>
          </div>
        </Card>
      )}

      {user?.is_merchant && (
        <Card title="承兑商信息" style={{ marginBottom: 16 }}>
          <Descriptions column={2} bordered>
            <Descriptions.Item label="商家名称">{user?.merchant_name}</Descriptions.Item>
            <Descriptions.Item label="保证金金额">{user?.deposit_amount} USDT</Descriptions.Item>
            <Descriptions.Item label="接单状态">
              <Tag color={user?.merchant_status === 1 ? 'success' : 'default'}>
                {user?.merchant_status === 1 ? '接单中' : '已下线'}
              </Tag>
            </Descriptions.Item>
            <Descriptions.Item label="评分">{user?.merchant_score || '-'}</Descriptions.Item>
            <Descriptions.Item label="成交笔数">{user?.merchant_orders || 0}</Descriptions.Item>
            <Descriptions.Item label="成交金额">{user?.merchant_amount || 0} USDT</Descriptions.Item>
          </Descriptions>
        </Card>
      )}

      <Card>
        <Tabs
          items={[
            {
              key: 'orders',
              label: '交易记录',
              children: (
                <Table
                  columns={orderColumns}
                  dataSource={user?.orders || []}
                  rowKey="order_id"
                  pagination={{ pageSize: 10 }}
                />
              ),
            },
            {
              key: 'logs',
              label: '操作日志',
              children: (
                <Table
                  columns={logColumns}
                  dataSource={logsData?.data?.list || []}
                  rowKey="id"
                  loading={logsLoading}
                  pagination={{
                    current: logPage,
                    pageSize: logPageSize,
                    total: logsData?.data?.total || 0,
                    showSizeChanger: true,
                    showQuickJumper: true,
                    showTotal: (total) => `共 ${total} 条`,
                    onChange: (p, ps) => {
                      setLogPage(p);
                      setLogPageSize(ps);
                    },
                  }}
                />
              ),
            },
          ]}
        />
      </Card>
    </div>
  );
}

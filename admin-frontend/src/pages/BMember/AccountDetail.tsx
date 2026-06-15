import { useState, useEffect } from 'react';
import { Card, Descriptions, Table, Tabs, Button, Modal, Form, Input, InputNumber, message, Tag } from 'antd';
import { useParams, useNavigate } from 'react-router-dom';
import { getBMemberAccountDetail, getBMemberBalanceLogs, adjustBMemberBalance } from '../../api/bmember';

const { TabPane } = Tabs;

export default function BMemberAccountDetail() {
  const { id } = useParams();
  const navigate = useNavigate();
  const [loading, setLoading] = useState(false);
  const [account, setAccount] = useState<any>(null);
  const [balanceLogs, setBalanceLogs] = useState([]);
  const [adjustModalVisible, setAdjustModalVisible] = useState(false);
  const [form] = Form.useForm();

  useEffect(() => {
    fetchAccountDetail();
    fetchBalanceLogs();
  }, [id]);

  const fetchAccountDetail = async () => {
    setLoading(true);
    try {
      const res = await getBMemberAccountDetail(Number(id));
      setAccount(res.data);
    } catch (error) {
      message.error('获取账户详情失败');
    } finally {
      setLoading(false);
    }
  };

  const fetchBalanceLogs = async () => {
    try {
      const res = await getBMemberBalanceLogs(Number(id), { per_page: 50 });
      setBalanceLogs((res as any).data?.data || (res as any).data || []);
    } catch (error) {
      message.error('获取余额日志失败');
    }
  };

  const handleAdjustBalance = async (values: any) => {
    try {
      await adjustBMemberBalance(Number(id), values);
      message.success('余额调整成功');
      setAdjustModalVisible(false);
      form.resetFields();
      fetchAccountDetail();
      fetchBalanceLogs();
    } catch (error) {
      message.error('余额调整失败');
    }
  };

  const balanceLogColumns = [
    {
      title: '时间',
      dataIndex: 'created_at',
      width: 180,
    },
    {
      title: '币种',
      dataIndex: 'coin_type',
      width: 80,
      render: (val: string) => val.toUpperCase(),
    },
    {
      title: '变动金额',
      dataIndex: 'amount',
      width: 150,
      render: (val: string) => {
        const isPositive = !val.startsWith('-');
        return (
          <span style={{ color: isPositive ? 'green' : 'red' }}>
            {isPositive ? '+' : ''}{val}
          </span>
        );
      },
    },
    {
      title: '变动前',
      dataIndex: 'balance_before',
      width: 120,
    },
    {
      title: '变动后',
      dataIndex: 'balance_after',
      width: 120,
    },
    {
      title: '类型',
      dataIndex: 'type',
      width: 120,
    },
    {
      title: '备注',
      dataIndex: 'memo',
      ellipsis: true,
    },
  ];

  if (!account) {
    return <div style={{ padding: 24 }}>加载中...</div>;
  }

  return (
    <div style={{ padding: 24 }}>
      <Button onClick={() => navigate('/bmember/accounts')} style={{ marginBottom: 16 }}>
        返回列表
      </Button>

      <Card title="账户信息" loading={loading}>
        <Descriptions column={2}>
          <Descriptions.Item label="账户ID">{account.id}</Descriptions.Item>
          <Descriptions.Item label="状态">
            <Tag color={account.status === 'active' ? 'green' : 'red'}>
              {account.status === 'active' ? '正常' : account.status === 'frozen' ? '冻结' : '禁用'}
            </Tag>
          </Descriptions.Item>
          <Descriptions.Item label="B端平台">{account.b_merchant?.name}</Descriptions.Item>
          <Descriptions.Item label="会员ID">{account.member_user_id}</Descriptions.Item>
          <Descriptions.Item label="会员名称">{account.member_user_name}</Descriptions.Item>
          <Descriptions.Item label="USDT可用余额">{account.usdt_balance}</Descriptions.Item>
          <Descriptions.Item label="USDT冻结余额">{account.usdt_frozen}</Descriptions.Item>
          <Descriptions.Item label="CNY可用余额">¥{account.cny_balance}</Descriptions.Item>
          <Descriptions.Item label="CNY冻结余额">¥{account.cny_frozen}</Descriptions.Item>
          <Descriptions.Item label="累计买入">{account.total_buy_amount} USDT</Descriptions.Item>
          <Descriptions.Item label="累计卖出">{account.total_sell_amount} USDT</Descriptions.Item>
          <Descriptions.Item label="总订单数">{account.total_orders}</Descriptions.Item>
          <Descriptions.Item label="最后交易时间">{account.last_trade_at || '-'}</Descriptions.Item>
          <Descriptions.Item label="创建时间">{account.created_at}</Descriptions.Item>
        </Descriptions>

        <Button type="primary" onClick={() => setAdjustModalVisible(true)} style={{ marginTop: 16 }}>
          调整余额
        </Button>
      </Card>

      <Card title="余额变动日志" style={{ marginTop: 16 }}>
        <Table
          columns={balanceLogColumns}
          dataSource={balanceLogs}
          rowKey="id"
          pagination={{ pageSize: 20 }}
        />
      </Card>

      <Modal
        title="调整余额"
        open={adjustModalVisible}
        onCancel={() => {
          setAdjustModalVisible(false);
          form.resetFields();
        }}
        footer={null}
      >
        <Form form={form} onFinish={handleAdjustBalance} layout="vertical">
          <Form.Item
            name="coin_type"
            label="币种"
            rules={[{ required: true, message: '请选择币种' }]}
          >
            <select className="ant-input">
              <option value="usdt">USDT</option>
              <option value="cny">CNY</option>
            </select>
          </Form.Item>

          <Form.Item
            name="amount"
            label="调整金额（正数为增加，负数为减少）"
            rules={[{ required: true, message: '请输入调整金额' }]}
          >
            <InputNumber style={{ width: '100%' }} placeholder="例如：100 或 -50" />
          </Form.Item>

          <Form.Item
            name="reason"
            label="调整原因"
            rules={[{ required: true, message: '请输入调整原因' }]}
          >
            <Input.TextArea rows={3} placeholder="请详细说明调整原因" />
          </Form.Item>

          <Form.Item>
            <Button type="primary" htmlType="submit" block>
              确认调整
            </Button>
          </Form.Item>
        </Form>
      </Modal>
    </div>
  );
}

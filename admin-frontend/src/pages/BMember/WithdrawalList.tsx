import { useState, useEffect } from 'react';
import { Table, Button, Tag, Select, Space, Modal, Form, Input, message } from 'antd';
import { getBMemberWithdrawals, reviewBMemberWithdrawal, completeBMemberWithdrawal } from '../../api/bmember';

const { Option } = Select;
const { TextArea } = Input;

export default function BMemberWithdrawalList() {
  const [loading, setLoading] = useState(false);
  const [withdrawals, setWithdrawals] = useState([]);
  const [pagination, setPagination] = useState({ current: 1, pageSize: 20, total: 0 });
  const [filters, setFilters] = useState({ status: 'pending' });
  const [rejectModalVisible, setRejectModalVisible] = useState(false);
  const [completeModalVisible, setCompleteModalVisible] = useState(false);
  const [currentWithdrawal, setCurrentWithdrawal] = useState<any>(null);
  const [rejectForm] = Form.useForm();
  const [completeForm] = Form.useForm();

  useEffect(() => {
    fetchWithdrawals();
  }, [pagination.current, filters]);

  const fetchWithdrawals = async () => {
    setLoading(true);
    try {
      const res = await getBMemberWithdrawals({
        page: pagination.current,
        per_page: pagination.pageSize,
        ...filters,
      });
      setWithdrawals((res as any).data?.list || (res as any).data?.data || []);
      setPagination({
        ...pagination,
        total: (res as any).data?.total || 0,
      });
    } catch (error) {
      message.error('获取提现记录失败');
    } finally {
      setLoading(false);
    }
  };

  const handleApprove = (withdrawal: any) => {
    Modal.confirm({
      title: '确认审核通过',
      content: `确定审核通过该提现申请吗？金额：¥${withdrawal.amount}`,
      onOk: async () => {
        try {
          await reviewBMemberWithdrawal(withdrawal.id, { approved: true });
          message.success('审核通过，请财务转账');
          fetchWithdrawals();
        } catch (error) {
          message.error('审核失败');
        }
      },
    });
  };

  const handleReject = (withdrawal: any) => {
    setCurrentWithdrawal(withdrawal);
    setRejectModalVisible(true);
  };

  const handleComplete = (withdrawal: any) => {
    setCurrentWithdrawal(withdrawal);
    setCompleteModalVisible(true);
  };

  const submitReject = async (values: any) => {
    try {
      await reviewBMemberWithdrawal(currentWithdrawal.id, {
        approved: false,
        reject_reason: values.reject_reason,
      });
      message.success('已拒绝');
      setRejectModalVisible(false);
      rejectForm.resetFields();
      fetchWithdrawals();
    } catch (error) {
      message.error('操作失败');
    }
  };

  const submitComplete = async (values: any) => {
    try {
      await completeBMemberWithdrawal(currentWithdrawal.id, values);
      message.success('提现已完成');
      setCompleteModalVisible(false);
      completeForm.resetFields();
      fetchWithdrawals();
    } catch (error) {
      message.error('操作失败');
    }
  };

  const columns = [
    {
      title: 'ID',
      dataIndex: 'id',
      width: 80,
    },
    {
      title: 'B端平台',
      dataIndex: ['b_merchant', 'name'],
      width: 150,
    },
    {
      title: '会员ID',
      dataIndex: 'member_user_id',
      width: 150,
    },
    {
      title: '币种',
      dataIndex: 'coin_type',
      width: 80,
      render: (val: string) => val.toUpperCase(),
    },
    {
      title: '提现金额',
      dataIndex: 'amount',
      width: 120,
      render: (val: string, record: any) => (
        <div>
          <div style={{ fontWeight: 'bold' }}>¥{val}</div>
          <div style={{ fontSize: 12, color: '#999' }}>手续费: ¥{record.fee}</div>
          <div style={{ fontSize: 12, color: 'green' }}>实际: ¥{record.actual_amount}</div>
        </div>
      ),
    },
    {
      title: '银行信息',
      width: 200,
      render: (_: any, record: any) => (
        <div style={{ fontSize: 12 }}>
          <div>{record.bank_name}</div>
          <div>{record.account_name}</div>
          <div>{record.bank_account}</div>
        </div>
      ),
    },
    {
      title: '状态',
      dataIndex: 'status',
      width: 100,
      render: (status: string) => {
        const colorMap: any = {
          pending: 'orange',
          processing: 'blue',
          completed: 'green',
          rejected: 'red',
        };
        const textMap: any = {
          pending: '待审核',
          processing: '处理中',
          completed: '已完成',
          rejected: '已拒绝',
        };
        return <Tag color={colorMap[status]}>{textMap[status]}</Tag>;
      },
    },
    {
      title: '拒绝原因',
      dataIndex: 'reject_reason',
      width: 150,
      ellipsis: true,
    },
    {
      title: '申请时间',
      dataIndex: 'created_at',
      width: 180,
    },
    {
      title: '完成时间',
      dataIndex: 'completed_at',
      width: 180,
    },
    {
      title: '操作',
      fixed: 'right' as const,
      width: 200,
      render: (_: any, record: any) => (
        <Space>
          {record.status === 'pending' && (
            <>
              <Button type="primary" size="small" onClick={() => handleApprove(record)}>
                通过
              </Button>
              <Button danger size="small" onClick={() => handleReject(record)}>
                拒绝
              </Button>
            </>
          )}
          {record.status === 'processing' && (
            <Button type="primary" size="small" onClick={() => handleComplete(record)}>
              完成转账
            </Button>
          )}
        </Space>
      ),
    },
  ];

  return (
    <div style={{ padding: 24 }}>
      <h2>CNY提现审核</h2>
      
      <Space style={{ marginBottom: 16 }}>
        <Select
          placeholder="状态"
          style={{ width: 120 }}
          value={filters.status}
          onChange={(value) => setFilters({ ...filters, status: value })}
        >
          <Option value="">全部</Option>
          <Option value="pending">待审核</Option>
          <Option value="processing">处理中</Option>
          <Option value="completed">已完成</Option>
          <Option value="rejected">已拒绝</Option>
        </Select>
      </Space>

      <Table
        loading={loading}
        columns={columns}
        dataSource={withdrawals}
        rowKey="id"
        scroll={{ x: 1600 }}
        sticky={{ offsetScroll: 0 }}
        pagination={{
          ...pagination,
          onChange: (page) => setPagination({ ...pagination, current: page }),
        }}
      />

      <Modal
        title="拒绝提现"
        open={rejectModalVisible}
        onCancel={() => {
          setRejectModalVisible(false);
          rejectForm.resetFields();
        }}
        footer={null}
      >
        <Form form={rejectForm} onFinish={submitReject} layout="vertical">
          <Form.Item
            name="reject_reason"
            label="拒绝原因"
            rules={[{ required: true, message: '请输入拒绝原因' }]}
          >
            <TextArea rows={4} placeholder="请详细说明拒绝原因" />
          </Form.Item>

          <Form.Item>
            <Button type="primary" danger htmlType="submit" block>
              确认拒绝
            </Button>
          </Form.Item>
        </Form>
      </Modal>

      <Modal
        title="完成提现"
        open={completeModalVisible}
        onCancel={() => {
          setCompleteModalVisible(false);
          completeForm.resetFields();
        }}
        footer={null}
      >
        <Form form={completeForm} onFinish={submitComplete} layout="vertical">
          <p>请确认已完成银行转账</p>
          <p><strong>收款人：</strong>{currentWithdrawal?.account_name}</p>
          <p><strong>银行账号：</strong>{currentWithdrawal?.bank_account}</p>
          <p><strong>转账金额：</strong>¥{currentWithdrawal?.actual_amount}</p>

          <Form.Item
            name="transfer_voucher"
            label="转账凭证（可选）"
          >
            <Input placeholder="转账凭证URL或备注" />
          </Form.Item>

          <Form.Item>
            <Button type="primary" htmlType="submit" block>
              确认已转账
            </Button>
          </Form.Item>
        </Form>
      </Modal>
    </div>
  );
}

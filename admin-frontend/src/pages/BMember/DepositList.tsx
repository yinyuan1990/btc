import { useState, useEffect } from 'react';
import { Table, Button, Tag, Select, Space, Modal, Form, Input, message, Image } from 'antd';
import { getBMemberDeposits, reviewBMemberDeposit } from '../../api/bmember';

const { Option } = Select;
const { TextArea } = Input;

export default function BMemberDepositList() {
  const [loading, setLoading] = useState(false);
  const [deposits, setDeposits] = useState([]);
  const [pagination, setPagination] = useState({ current: 1, pageSize: 20, total: 0 });
  const [filters, setFilters] = useState({ status: 'pending' });
  const [reviewModalVisible, setReviewModalVisible] = useState(false);
  const [currentDeposit, setCurrentDeposit] = useState<any>(null);
  const [form] = Form.useForm();

  useEffect(() => {
    fetchDeposits();
  }, [pagination.current, filters]);

  const fetchDeposits = async () => {
    setLoading(true);
    try {
      const res = await getBMemberDeposits({
        page: pagination.current,
        per_page: pagination.pageSize,
        ...filters,
      });
      // res 是拦截器处理后的 response.data，包含 code/data/total
      setDeposits((res as any).data?.list || (res as any).data?.data || []);
      setPagination({
        ...pagination,
        total: (res as any).data?.total || 0,
      });
    } catch (error) {
      message.error('获取充值记录失败');
    } finally {
      setLoading(false);
    }
  };

  const handleReview = (deposit: any, approved: boolean) => {
    setCurrentDeposit(deposit);
    if (approved) {
      Modal.confirm({
        title: '确认审核通过',
        content: `确定审核通过该充值申请吗？金额：¥${deposit.amount}`,
        onOk: async () => {
          try {
            await reviewBMemberDeposit(deposit.id, { approved: true });
            message.success('审核通过');
            fetchDeposits();
          } catch (error) {
            message.error('审核失败');
          }
        },
      });
    } else {
      setReviewModalVisible(true);
    }
  };

  const handleReject = async (values: any) => {
    try {
      await reviewBMemberDeposit(currentDeposit.id, {
        approved: false,
        reject_reason: values.reject_reason,
      });
      message.success('已拒绝');
      setReviewModalVisible(false);
      form.resetFields();
      fetchDeposits();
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
      title: '充值金额',
      dataIndex: 'amount',
      width: 120,
      render: (val: string, record: any) => (
        <span style={{ fontWeight: 'bold' }}>
          {record.coin_type === 'cny' ? '¥' : ''}{val}
        </span>
      ),
    },
    {
      title: '转账凭证',
      dataIndex: 'transfer_voucher',
      width: 120,
      render: (val: string) => val ? <Image src={val} width={60} /> : '-',
    },
    {
      title: '状态',
      dataIndex: 'status',
      width: 100,
      render: (status: string) => {
        const colorMap: any = {
          pending: 'orange',
          confirmed: 'green',
          rejected: 'red',
        };
        const textMap: any = {
          pending: '待审核',
          confirmed: '已通过',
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
      title: '审核时间',
      dataIndex: 'confirmed_at',
      width: 180,
    },
    {
      title: '操作',
      fixed: 'right' as const,
      width: 180,
      render: (_: any, record: any) => (
        record.status === 'pending' ? (
          <Space>
            <Button type="primary" size="small" onClick={() => handleReview(record, true)}>
              通过
            </Button>
            <Button danger size="small" onClick={() => handleReview(record, false)}>
              拒绝
            </Button>
          </Space>
        ) : null
      ),
    },
  ];

  return (
    <div style={{ padding: 24 }}>
      <h2>CNY充值审核</h2>
      
      <Space style={{ marginBottom: 16 }}>
        <Select
          placeholder="状态"
          style={{ width: 120 }}
          value={filters.status}
          onChange={(value) => setFilters({ ...filters, status: value })}
        >
          <Option value="">全部</Option>
          <Option value="pending">待审核</Option>
          <Option value="confirmed">已通过</Option>
          <Option value="rejected">已拒绝</Option>
        </Select>
      </Space>

      <Table
        loading={loading}
        columns={columns}
        dataSource={deposits}
        rowKey="id"
        scroll={{ x: 1500 }}
        sticky={{ offsetScroll: 0 }}
        pagination={{
          ...pagination,
          onChange: (page) => setPagination({ ...pagination, current: page }),
        }}
      />

      <Modal
        title="拒绝充值"
        open={reviewModalVisible}
        onCancel={() => {
          setReviewModalVisible(false);
          form.resetFields();
        }}
        footer={null}
      >
        <Form form={form} onFinish={handleReject} layout="vertical">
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
    </div>
  );
}

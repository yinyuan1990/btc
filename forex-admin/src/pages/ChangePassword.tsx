import { Card, Form, Input, Button, message } from 'antd';
import { useMutation } from '@tanstack/react-query';
import request from '@/lib/request';

export default function ChangePassword() {
  const [form] = Form.useForm();

  const mutation = useMutation({
    mutationFn: (values: { old_password: string; new_password: string }) =>
      request.post('/change-password', values),
    onSuccess: () => {
      message.success('密码修改成功，请重新登录');
      form.resetFields();
      setTimeout(() => {
        localStorage.removeItem('forex_token');
        localStorage.removeItem('forex_platform');
        window.location.href = '/login';
      }, 1500);
    },
  });

  return (
    <div>
      <h2 style={{ marginBottom: 24 }}>修改密码</h2>
      <Card style={{ maxWidth: 500 }}>
        <Form form={form} layout="vertical" onFinish={(v) => mutation.mutate(v)}>
          <Form.Item name="old_password" label="原密码" rules={[{ required: true, message: '请输入原密码' }]}>
            <Input.Password placeholder="请输入原密码" />
          </Form.Item>
          <Form.Item name="new_password" label="新密码" rules={[{ required: true, message: '请输入新密码' }, { min: 8, message: '至少8位' }]}>
            <Input.Password placeholder="新密码（8-16位）" maxLength={16} />
          </Form.Item>
          <Form.Item name="confirm_password" label="确认新密码" dependencies={['new_password']}
            rules={[
              { required: true, message: '请确认新密码' },
              ({ getFieldValue }) => ({
                validator(_, value) {
                  if (!value || getFieldValue('new_password') === value) return Promise.resolve();
                  return Promise.reject(new Error('两次密码不一致'));
                },
              }),
            ]}>
            <Input.Password placeholder="再次输入新密码" maxLength={16} />
          </Form.Item>
          <Form.Item>
            <Button type="primary" htmlType="submit" loading={mutation.isPending}>确认修改</Button>
          </Form.Item>
        </Form>
      </Card>
    </div>
  );
}

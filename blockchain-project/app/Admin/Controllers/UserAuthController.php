<?php

namespace App\Admin\Controllers;

use App\Admin\Actions\User\CheckAuth;
use App\Admin\Actions\User\PassUserAuth;
use App\Admin\Actions\User\RejectUserAuth;
use App\Models\Agent;
use App\Models\AgentGrade;
use App\Models\UserAuth;
use Dcat\Admin\Form;
use Dcat\Admin\Grid;
use Dcat\Admin\Show;
use Dcat\Admin\Controllers\AdminController;

class UserAuthController extends AdminController
{
    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        return Grid::make(UserAuth::with(['user']), function (Grid $grid) {
            $grid->model()->orderByRaw("FIELD(status," . implode(",", [1, 0, 3, 2]) . ")")->orderByDesc('created_at');
            $grid->actions(function (Grid\Displayers\Actions $actions) {
                $actions->disableDelete();
                $actions->disableQuickEdit();
                $actions->disableEdit();
                $actions->disableView();

                if ($actions->row->status == UserAuth::STATUS_WAIT) {
                    $actions->append(new CheckAuth());
                }
            });

            $grid->disableCreateButton();
            $grid->disableDeleteButton();
            $grid->disableEditButton();

            $grid->tools([
                new PassUserAuth(),
                new RejectUserAuth(),
            ]);

            $grid->toolsWithOutline(false);

            $grid->id->sortable();

            $grid->user_id;
            $grid->realname;
            $grid->country_code;
            $grid->id_card;
            $grid->front_img->image('', 50, 50);
            $grid->back_img->image('', 50, 50);
            $grid->hand_img->image('', 50, 50);
            $grid->check_time;
            $grid->primary_status->using(UserAuth::$primaryStatusMap)->dot([0 => 'default', 1 => 'success']);
            $grid->status->using(UserAuth::$statusMap)->dot([0 => 'default', 1 => 'danger', 2 => 'success', 3 => 'primary'])->filter(
                Grid\Column\Filter\In::make(UserAuth::$statusMap)
            );
            $grid->created_at->sortable();
            //            $grid->updated_at->sortable();

            $grid->filter(function (Grid\Filter $filter) {
                $filter->equal('user_id', '会员ID')->width(3);
                $filter->where('username', function ($q) {
                    $username = $this->input;
                    $q->whereHas('user', function ($q) use ($username) {
                        $q->where('username', $username)->orWhere('phone', $username)->orWhere('email', $username);
                    });
                }, "用户名/手机/邮箱")->width(3);
                $filter->equal('status', '高级认证')->select(UserAuth::$statusMap)->width(3);
            });
        });
    }

    /**
     * Make a show builder.
     *
     * @param mixed $id
     *
     * @return Show
     */
    protected function detail($id)
    {
        return Show::make($id, new UserAuth(), function (Show $show) {
            $show->id;
            $show->user_id;
            $show->realname;
            $show->country_code;
            $show->id_card;
            $show->front_img->image('', 200, 200);
            $show->back_img->image('', 200, 200);
            $show->hand_img->image('', 200, 200);
            
            // 显示OCR识别结果
            $show->field('ocr_info', 'OCR识别结果')->as(function ($value) {
                $auth = $this;
                $ocrResult = json_decode($auth->ocr_result ?? '{}', true);
                $ocrVerified = $auth->ocr_verified ?? 0;
                $compareResult = json_decode($auth->ocr_compare_result ?? '{}', true);
                
                if (empty($ocrResult)) {
                    return '<span style="color: #999;">未进行OCR识别</span>';
                }
                
                $html = '<div style="padding: 10px; background: #f5f5f5; border-radius: 4px;">';
                
                // OCR验证状态
                if ($ocrVerified) {
                    $html .= '<div style="color: #52c41a; margin-bottom: 10px;"><strong>✓ OCR验证通过</strong></div>';
                } else {
                    $html .= '<div style="color: #ff4d4f; margin-bottom: 10px;"><strong>✗ OCR验证未通过</strong></div>';
                }
                
                // 识别结果
                if (!empty($ocrResult['front'])) {
                    $front = $ocrResult['front'];
                    $html .= '<div style="margin-bottom: 10px;"><strong>身份证正面识别结果：</strong></div>';
                    $html .= '<div style="margin-left: 20px; margin-bottom: 10px;">';
                    $html .= '<div>姓名: ' . ($front['name'] ?? '-') . '</div>';
                    $html .= '<div>身份证号: ' . ($front['id_card'] ?? '-') . '</div>';
                    $html .= '<div>地址: ' . ($front['address'] ?? '-') . '</div>';
                    $html .= '<div>生日: ' . ($front['birthday'] ?? '-') . '</div>';
                    $html .= '</div>';
                }
                
                // 比对结果
                if (!empty($compareResult)) {
                    $html .= '<div style="margin-top: 10px; padding-top: 10px; border-top: 1px solid #ddd;"><strong>信息比对结果：</strong></div>';
                    $html .= '<div style="margin-left: 20px;">';
                    $html .= '<div>姓名匹配: ' . ($compareResult['name_match'] ? '<span style="color: #52c41a;">✓</span>' : '<span style="color: #ff4d4f;">✗</span>') . '</div>';
                    $html .= '<div>身份证号匹配: ' . ($compareResult['id_card_match'] ? '<span style="color: #52c41a;">✓</span>' : '<span style="color: #ff4d4f;">✗</span>') . '</div>';
                    if (!empty($compareResult['recognized_name'])) {
                        $html .= '<div style="margin-top: 5px; color: #666;">OCR识别姓名: ' . $compareResult['recognized_name'] . '</div>';
                    }
                    if (!empty($compareResult['recognized_id_card'])) {
                        $html .= '<div style="color: #666;">OCR识别身份证号: ' . $compareResult['recognized_id_card'] . '</div>';
                    }
                    $html .= '</div>';
                }
                
                $html .= '</div>';
                return $html;
            })->unescape();
            
            $show->check_time;
            $show->status;
            $show->created_at;
            $show->updated_at;
        });
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        return Form::make(new UserAuth(), function (Form $form) {
            $form->display('id');
            $form->text('user_id');
            $form->text('realname');
            $form->text('country_code');
            $form->text('id_card');
            $form->text('front_img');
            $form->text('back_img');
            $form->text('hand_img');
            $form->text('check_time');
            $form->text('status');

            $form->display('created_at');
            $form->display('updated_at');
        });
    }
}

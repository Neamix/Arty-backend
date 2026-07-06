## Stage One 


# Main formate of response
The user will receive in case of success
{
    status: true,
    payload: user data
}


# Authentication System 

The user will enter the following To register 
- name 
- email
- password 
- password_confirmation
- workspace_name  


The user will enter the following to login
- email
- password


# Password Reset 

The main flow that the user will 
- send forget password and he will get otp email  
- he will enter otp and verify  
- if the otp is valid he will get sucess message so the front will redirect him to reset password



The user will enter the following to forget password
- email 

The user will enter the following to Verify Password OTP 
- email 
- otp 

The user will enter the following to reset password 
- email 
- otp
- password
- password_confirmation

# Invitation 

The user will 
- enter email address of the user choose the role (Admin,Member) (Change the rules to be rule based not rule permission based for now)
- the user will receive the email address like http://artmes.com?invitation-url=2312312312312312312312adasdasdasd
- the system will check that this invitation is valid and must be at most 1 day ago in case that this invalid in form request it should return 422 
- in case it valid the status of user will change to active 




